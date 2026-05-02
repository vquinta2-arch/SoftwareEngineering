<?php
require_once 'session_config.php'; // This replaces your old session_start()

include 'auth.php';
require_user_ids(); // Ensure Admin access

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
$adminUserId = (int)($_SESSION['user_id'] ?? 0);

// --- DYNAMIC METRICS FOR DASHBOARD ---
$metrics = ['users' => 0, 'reservations' => 0, 'classes' => 0];
$resUsers = $conn->query("SELECT COUNT(*) as cnt FROM Users");
if ($resUsers) $metrics['users'] = $resUsers->fetch_assoc()['cnt'];

$resRes = $conn->query("SELECT COUNT(*) as cnt FROM Reservations");
if ($resRes) $metrics['reservations'] = $resRes->fetch_assoc()['cnt'];

$resClass = $conn->query("SELECT COUNT(*) as cnt FROM Classes");
if ($resClass) $metrics['classes'] = $resClass->fetch_assoc()['cnt'];

// --- LOGIC HANDLING: OVERRIDES ---
$overrideTargets = [
    'classes' => [
        'label' => 'Classes (Override)', 'table' => 'Classes',
        'keys' => ['ClassID' => 'Class ID', 'FacilityID' => 'Facility ID'],
        // Admin overrides are limited to current/future records.
        'date_guard' => "TIMESTAMP(Class_Date, Class_Start_Time) >= NOW()"
    ],
    'reservations' => [
        'label' => 'Reservations (Override)', 'table' => 'Reservations',
        'keys' => ['ClassID' => 'Class ID', 'UserID' => 'User ID'],
        // Reservation guard uses class schedule context.
        'date_guard' => "ClassID IN (SELECT c.ClassID FROM Classes c WHERE TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW())"
    ]
];

$statusType = ''; $statusMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['execute_override'])) {
    $targetKey = $_POST['target'] ?? '';
    $reason = trim($_POST['admin_reason'] ?? '');
    if (isset($overrideTargets[$targetKey]) && strlen($reason) >= 10) {
        $target = $overrideTargets[$targetKey];
        $whereParts = []; $values = []; $types = '';
        foreach ($target['keys'] as $col => $label) {
            $whereParts[] = "$col = ?"; $types .= 'i';
            $values[] = (int)($_POST[$col] ?? 0);
        }
        $whereClause = implode(' AND ', $whereParts);
        $sql = "UPDATE {$target['table']} SET Status = 'deactivated', Cancel_Reason = ?, Cancelled_By_UserID = ?, Cancelled_At = NOW() WHERE $whereClause AND {$target['date_guard']} AND Status = 'active' LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si" . $types, $reason, $adminUserId, ...$values);

        if ($stmt->execute() && $conn->affected_rows > 0) {
            $statusType = 'success'; $statusMessage = "Override successful.";

            // When a class is cancelled, mark all active reservations cancelled too.
            if ($targetKey === 'classes') {
                $cascadeStmt = $conn->prepare(
                    "UPDATE Reservations
                     SET Status = 'deactivated',
                         Cancel_Reason = ?,
                         Cancelled_By_UserID = ?,
                         Cancelled_At = NOW()
                     WHERE ClassID = ? AND Status = 'active'"
                );
                $classIDForCascade = (int)($_POST['ClassID'] ?? 0);
                $cascadeStmt->bind_param("sii", $reason, $adminUserId, $classIDForCascade);
                $cascadeStmt->execute();
                $cascadeStmt->close();
            }

            // --- START N8N NOTIFICATION LOGIC ---
            $classID = (int)($_POST['ClassID'] ?? 0);

            // JOINed FacilityRooms to fix the 'Room_Name' column error
            $classStmt = $conn->prepare("
                SELECT c.Title, c.Class_Date, c.Class_Start_Time, f.Facility_Name, fr.Room_Name,
                       u_inst.Email AS InstEmail, u_inst.First_Name AS InstFName, u_inst.Last_Name AS InstLName
                FROM Classes c
                JOIN Facilities f ON f.FacilityID = c.FacilityID
                JOIN FacilityRooms fr ON fr.FacilityRoomID = c.FacilityRoomID
                LEFT JOIN Instructors i ON i.InstructID = c.InstructID
                LEFT JOIN Users u_inst ON u_inst.UserID = i.UserID
                WHERE c.ClassID = ?
            ");
            $classStmt->bind_param('i', $classID);
            $classStmt->execute();
            $classData = $classStmt->get_result()->fetch_assoc();

            if ($classData) {
                $webhookData = [
                    "type" => "admin_override_notification",
                    "class_title" => $classData['Title'],
                    "class_date" => $classData['Class_Date'],
                    "class_start_time" => $classData['Class_Start_Time'],
                    "facility_name" => $classData['Facility_Name'],
                    "room_name" => $classData['Room_Name'],
                    "cancellation_reason" => $reason,
                    "recipients" => []
                ];

                if ($targetKey === 'classes') {
                    if ($classData['InstEmail']) {
                        $webhookData['recipients'][] = [
                            "email" => $classData['InstEmail'],
                            "first_name" => $classData['InstFName'],
                            "last_name" => $classData['InstLName'],
                            "role" => "instructor"
                        ];
                    }
                    $uStmt = $conn->prepare("SELECT u.Email, u.First_Name, u.Last_Name FROM Reservations r JOIN Users u ON u.UserID = r.UserID WHERE r.ClassID = ?");
                    $uStmt->bind_param('i', $classID);
                    $uStmt->execute();
                    $users = $uStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    foreach ($users as $u) {
                        $webhookData['recipients'][] = [
                            "email" => $u['Email'],
                            "first_name" => $u['First_Name'],
                            "last_name" => $u['Last_Name'],
                            "role" => "student"
                        ];
                    }
                } else {
                    $userID = (int)($_POST['UserID'] ?? 0);
                    $uStmt = $conn->prepare("SELECT Email, First_Name, Last_Name FROM Users WHERE UserID = ?");
                    $uStmt->bind_param('i', $userID);
                    $uStmt->execute();
                    $u = $uStmt->get_result()->fetch_assoc();
                    if ($u) {
                        $webhookData['recipients'][] = [
                            "email" => $u['Email'],
                            "first_name" => $u['First_Name'],
                            "last_name" => $u['Last_Name'],
                            "role" => "student"
                        ];
                    }

                    // Notify assigned instructor too when a specific reservation is overridden.
                    if (!empty($classData['InstEmail'])) {
                        $webhookData['recipients'][] = [
                            "email" => $classData['InstEmail'],
                            "first_name" => $classData['InstFName'],
                            "last_name" => $classData['InstLName'],
                            "role" => "instructor"
                        ];
                    }
                }

                if (!empty($webhookData['recipients'])) {
                    $ch = curl_init($env['N8N_WEBHOOK_CLASS_CANCEL']);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($webhookData));
                    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                    curl_exec($ch);
                    curl_close($ch);
                    $statusMessage .= " Notifications sent.";
                }
            }
        } else {
            $statusType = 'error'; $statusMessage = "Action failed: Record not found, inactive, or not current/future.";
        }
    }
}

// Recent cancellation log for admin auditing and sprint-demo visibility.
$recentCancellations = [];
$cancelLogBaseSql = "
    SELECT
        r.ClassID,
        r.UserID,
        c.Title AS Class_Title,
        c.Class_Date,
        c.Class_Start_Time,
        r.Cancel_Reason,
        r.Cancelled_At,
        COALESCE(CONCAT(u_user.First_Name, ' ', u_user.Last_Name), CONCAT('User #', r.UserID)) AS Reserved_User,
        COALESCE(CONCAT(u_cancel.First_Name, ' ', u_cancel.Last_Name), 'Unknown') AS Cancelled_By_Name,
        CASE
            WHEN r.Cancelled_By_UserID IN (SELECT UserID FROM Admins) THEN 'admin'
            WHEN r.Cancelled_By_UserID IN (
                SELECT UserID FROM Instructors
                UNION
                SELECT UserID FROM FacilityManagers
            ) THEN 'staff'
            ELSE 'user'
        END AS Cancelled_By_Role
    FROM Reservations r
    JOIN Classes c ON c.ClassID = r.ClassID
    LEFT JOIN Users u_user ON u_user.UserID = r.UserID
    LEFT JOIN Users u_cancel ON u_cancel.UserID = r.Cancelled_By_UserID
    WHERE r.Status = 'deactivated'
";
$cancelLogSql = $cancelLogBaseSql . " ORDER BY r.Cancelled_At DESC LIMIT 50";
$cancelLogResult = $conn->query($cancelLogSql);
if ($cancelLogResult) {
    while ($row = $cancelLogResult->fetch_assoc()) {
        $recentCancellations[] = $row;
    }
}

// CSV export for audit/reporting demos.
if (isset($_GET['export']) && $_GET['export'] === 'cancellations_csv') {
    $exportSql = $cancelLogBaseSql . " ORDER BY r.Cancelled_At DESC LIMIT 5000";
    $exportResult = $conn->query($exportSql);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cancellations_log.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Cancelled_At', 'ClassID', 'Class_Title', 'Class_Date', 'Class_Start_Time', 'Reserved_UserID', 'Reserved_User', 'Cancelled_By', 'Cancelled_By_Role', 'Cancel_Reason']);

    if ($exportResult) {
        while ($row = $exportResult->fetch_assoc()) {
            fputcsv($out, [
                $row['Cancelled_At'],
                $row['ClassID'],
                $row['Class_Title'],
                $row['Class_Date'],
                $row['Class_Start_Time'],
                $row['UserID'],
                $row['Reserved_User'],
                $row['Cancelled_By_Name'],
                $row['Cancelled_By_Role'],
                $row['Cancel_Reason']
            ]);
        }
    }

    fclose($out);
    $conn->close();
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unified Admin Portal - FitAustin</title>
    <link rel="stylesheet" href="home_page_styles.css">
    <style>
        /* Updated for a larger, "Wide-Screen" window feel */
        .portal-container {
            padding: 40px 20px;
            max-width: 95%;
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }
        .admin-nav { display: flex; gap: 15px; margin-bottom: 40px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 15px; overflow-x: auto; }
        .tab-btn { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: white; padding: 12px 24px; border-radius: 12px; cursor: pointer; transition: 0.3s; white-space: nowrap; }
        .tab-btn.active { background: var(--primary-gradient, #38bdf8); border-color: transparent; font-weight: bold; }
        .tab-content { display: none; }
        .tab-content.active { display: block; animation: fadeIn 0.4s ease forwards; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .glass-panel { background: rgba(255, 255, 255, 0.05); backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.1); padding: 25px; border-radius: 20px; margin-bottom: 20px; }
        .admin-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 0.75rem; color: rgba(255,255,255,0.6); margin-bottom: 5px; text-transform: uppercase; }
        input, textarea { width: 100%; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 10px; color: white; }

        /* Significantly increased height to minimize double scrolling */
        .iframe-container {
            width: 100%;
            height: 1200px;
            border: none;
            border-radius: 15px;
            background: white;
        }
        .status-msg.success { color: #4ade80; background: rgba(74, 222, 128, 0.1); border: 1px solid #4ade80; }
        .status-msg.error { color: #f87171; background: rgba(248, 113, 113, 0.1); border: 1px solid #f87171; }
    </style>
</head>
<body>
    <div class="gradient-bg">
        <div class="orb orb1"></div><div class="orb orb2"></div><div class="orb orb3"></div>
    </div>

    <?php include 'nav_header.php'; ?>

    <main class="portal-container">
        <div class="hero-content" style="text-align: left; margin-bottom: 30px;">
            <h1>Unified <span class="gradient-text">Admin Portal</span></h1>
            <p>Admin Session Active | ID: #<?php echo $adminUserId; ?></p>
        </div>

        <?php if ($statusMessage): ?>
            <div class="status-msg <?php echo $statusType; ?>" style="margin-bottom:20px; padding:15px; border-radius:10px; text-align:center;">
                <?php echo htmlspecialchars($statusMessage); ?>
            </div>
        <?php endif; ?>

        <nav class="admin-nav">
            <button class="tab-btn active" onclick="openTab(event, 'analytics')">Dashboard & Analytics</button>
            <button class="tab-btn" onclick="openTab(event, 'assets')">Manage Assets</button>
            <button class="tab-btn" onclick="openTab(event, 'classes')">All Classes</button>
            <button class="tab-btn" onclick="openTab(event, 'reservations')">All Reservations</button>
            <button class="tab-btn" onclick="openTab(event, 'users')">User Management</button>
            <button class="tab-btn" onclick="openTab(event, 'overrides')">System Overrides</button>
            <button class="tab-btn" onclick="openTab(event, 'cancel_log')">Cancellations Log</button>
        </nav>

        <section id="analytics" class="tab-content active">
            <div class="admin-grid">
                <div class="glass-panel"><h3>Active Classes</h3><p class="gradient-text" style="font-size: 2rem;"><?php echo $metrics['classes']; ?></p></div>
                <div class="glass-panel"><h3>Total Bookings</h3><p class="gradient-text" style="font-size: 2rem;"><?php echo $metrics['reservations']; ?></p></div>
                <div class="glass-panel"><h3>Registered Users</h3><p class="gradient-text" style="font-size: 2rem;"><?php echo $metrics['users']; ?></p></div>
            </div>
            <div class="glass-panel">
                <h3>Full Analytics Dashboard</h3>
                <p style="color: rgba(255,255,255,0.6); font-size: 0.9rem; margin: 8px 0 16px;">
                    All-time and current-month metrics including top users, top staff, requested items, and cancellation breakdown.
                </p>
                <iframe src="admin_analytics.php" class="iframe-container" style="background: #041623;"></iframe>
            </div>
            <div class="glass-panel">
                <h3>Quick Links</h3>
                <div style="display: flex; gap: 10px; margin-top: 15px;">
                    <a href="inventory_page.php" class="login-btn" style="text-decoration:none; display:inline-block;">View Inventory</a>
                    <a href="create_class.php" class="login-btn" style="text-decoration:none; display:inline-block; background: var(--secondary-color);">Create New Class</a>
                </div>
            </div>
        </section>

        <section id="assets" class="tab-content">
            <div class="glass-panel">
                <h3>Manage Assets</h3>
                <iframe src="admin_delete_assets.php" class="iframe-container"></iframe>
            </div>
        </section>

        <section id="classes" class="tab-content">
            <div class="glass-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h3>All Classes</h3>
                    <a href="create_class.php" class="login-btn" style="padding: 8px 16px; text-decoration:none;">+ Create New Class</a>
                </div>
                <iframe src="view_all_classes.php" class="iframe-container"></iframe>
            </div>
        </section>

        <section id="reservations" class="tab-content">
            <div class="glass-panel">
                <h3>All Reservations</h3>
                <iframe src="view_all_reservations.php" class="iframe-container"></iframe>
            </div>
        </section>

        <section id="users" class="tab-content">
            <div class="glass-panel">
                <h3>System Users</h3>
                <iframe src="view_all_users.php" class="iframe-container"></iframe>
            </div>
        </section>

        <section id="overrides" class="tab-content">
            <div class="admin-grid">
                <?php foreach ($overrideTargets as $key => $target): ?>
                    <div class="glass-panel">
                        <h3><?php echo $target['label']; ?></h3>
                        <form method="POST" onsubmit="return confirm('Execute this override?');">
                            <input type="hidden" name="target" value="<?php echo $key; ?>">
                            <?php foreach ($target['keys'] as $col => $label): ?>
                                <div class="form-group">
                                    <label><?php echo $label; ?></label>
                                    <input type="text" name="fields[<?php echo $col; ?>]" required placeholder="New Value">
                                </div>
                            <?php endforeach; ?>
                            <div class="form-group">
                                <label>Justification</label>
                                <textarea name="admin_reason" required placeholder="Describe why this action is necessary..."></textarea>
                            </div>
                            <button type="submit" name="execute_override" class="btn btn-primary" style="width:100%; cursor:pointer; background: var(--primary-gradient); color: white; border: none; padding: 12px; border-radius: 8px;">
                                Execute Override
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section id="cancel_log" class="tab-content">
            <div class="glass-panel">
                <h3>Recent Reservation Cancellations</h3>
                <p style="color: rgba(255,255,255,0.65); font-size: 0.9rem; margin-bottom: 14px;">
                    Tracks who canceled, cancellation role, reason, and timestamp. This view reads retained reservation records.
                </p>
                <div style="margin-bottom: 12px;">
                    <a href="admin_unified_portal.php?export=cancellations_csv" class="login-btn" style="text-decoration:none; display:inline-block;">
                        Export CSV
                    </a>
                </div>

                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse: collapse; font-size: 0.9rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.2); text-align:left;">
                                <th style="padding: 10px 8px;">Cancelled At</th>
                                <th style="padding: 10px 8px;">Class</th>
                                <th style="padding: 10px 8px;">Reserved User</th>
                                <th style="padding: 10px 8px;">Cancelled By</th>
                                <th style="padding: 10px 8px;">Role</th>
                                <th style="padding: 10px 8px;">Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentCancellations)): ?>
                                <tr>
                                    <td colspan="6" style="padding: 12px 8px; color: rgba(255,255,255,0.7);">No cancellations recorded yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentCancellations as $row): ?>
                                    <tr style="border-bottom: 1px solid rgba(255,255,255,0.1);">
                                        <td style="padding: 10px 8px;"><?php echo htmlspecialchars((string)$row['Cancelled_At']); ?></td>
                                        <td style="padding: 10px 8px;">
                                            #<?php echo (int)$row['ClassID']; ?>
                                            <?php echo htmlspecialchars((string)$row['Class_Title']); ?>
                                            <div style="color: rgba(255,255,255,0.6); font-size: 0.8rem;">
                                                <?php echo htmlspecialchars((string)$row['Class_Date']); ?> <?php echo htmlspecialchars((string)$row['Class_Start_Time']); ?>
                                            </div>
                                        </td>
                                        <td style="padding: 10px 8px;">
                                            #<?php echo (int)$row['UserID']; ?> <?php echo htmlspecialchars((string)$row['Reserved_User']); ?>
                                        </td>
                                        <td style="padding: 10px 8px;"><?php echo htmlspecialchars((string)$row['Cancelled_By_Name']); ?></td>
                                        <td style="padding: 10px 8px; text-transform: uppercase; letter-spacing: 0.06em;"><?php echo htmlspecialchars((string)$row['Cancelled_By_Role']); ?></td>
                                        <td style="padding: 10px 8px;"><?php echo htmlspecialchars((string)($row['Cancel_Reason'] ?? '')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>

    <script>
        function openTab(evt, tabName) {
            var i, tabcontent, tablinks;
            tabcontent = document.getElementsByClassName("tab-content");
            for (i = 0; i < tabcontent.length; i++) { tabcontent[i].style.display = "none"; }
            tablinks = document.getElementsByClassName("tab-btn");
            for (i = 0; i < tablinks.length; i++) { tablinks[i].className = tablinks[i].className.replace(" active", ""); }
            document.getElementById(tabName).style.display = "block";
            evt.currentTarget.className += " active";
        }
    </script>
</body>
</html>
