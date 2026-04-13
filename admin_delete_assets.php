<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

include 'auth.php';
require_user_ids(); // Admin-only gate

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die('Failed to load .env file');
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die('DB Connection failed: ' . $conn->connect_error);
}

// Keep actor ID once so every preview/delete log entry can be tied to an admin account.
$adminUserId = (int)($_SESSION['user_id'] ?? 0);

// Create audit table on demand so the page can be deployed without a separate migration step.
$auditTableSql = "
CREATE TABLE IF NOT EXISTS Admin_Delete_Audit (
    AuditID INT AUTO_INCREMENT PRIMARY KEY,
    AdminUserID INT NOT NULL,
    TargetKey VARCHAR(60) NOT NULL,
    TargetTable VARCHAR(80) NOT NULL,
    KeyJson TEXT NOT NULL,
    ImpactJson TEXT NULL,
    ActionType VARCHAR(20) NOT NULL,
    Status VARCHAR(20) NOT NULL,
    Message VARCHAR(255) NULL,
    CreatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";
$conn->query($auditTableSql);

// Strict allowlist of supported delete targets; prevents arbitrary table/column deletion input.
$deleteTargets = [
    'users' => [
        'label' => 'Users',
        'table' => 'Users',
        'description' => 'Delete one user by UserID. Related UserInfo rows are removed via cascade.',
        'keys' => [
            'UserID' => 'User ID'
        ]
    ],
    'admins' => [
        'label' => 'Admins',
        'table' => 'Admins',
        'description' => 'Delete one admin assignment by AdminID and UserID.',
        'keys' => [
            'AdminID' => 'Admin ID',
            'UserID' => 'User ID'
        ]
    ],
    'instructors' => [
        'label' => 'Instructors',
        'table' => 'Instructors',
        'description' => 'Delete one instructor record by InstructID and UserID.',
        'keys' => [
            'InstructID' => 'Instructor ID',
            'UserID' => 'User ID'
        ]
    ],
    'facilities' => [
        'label' => 'Facilities',
        'table' => 'Facilities',
        'description' => 'Delete one facility by FacilityID.',
        'keys' => [
            'FacilityID' => 'Facility ID'
        ]
    ],
    'facility_managers' => [
        'label' => 'FacilityManagers',
        'table' => 'FacilityManagers',
        'description' => 'Delete one facility manager assignment by FacilityManagerID and UserID.',
        'keys' => [
            'FacilityManagerID' => 'Facility Manager ID',
            'UserID' => 'User ID'
        ]
    ],
    'facility_rooms' => [
        'label' => 'FacilityRooms',
        'table' => 'FacilityRooms',
        'description' => 'Delete one room by FacilityRoomID and FacilityID.',
        'keys' => [
            'FacilityRoomID' => 'Facility Room ID',
            'FacilityID' => 'Facility ID'
        ]
    ],
    'classes' => [
        'label' => 'Classes',
        'table' => 'Classes',
        'description' => 'Delete one class by ClassID, FacilityID, and FacilityRoomID.',
        'keys' => [
            'ClassID' => 'Class ID',
            'FacilityID' => 'Facility ID',
            'FacilityRoomID' => 'Facility Room ID'
        ]
    ],
    'equipment' => [
        'label' => 'Equipment',
        'table' => 'Equipment',
        'description' => 'Delete one equipment row by EquipmentID and FacilityID.',
        'keys' => [
            'EquipmentID' => 'Equipment ID',
            'FacilityID' => 'Facility ID'
        ]
    ],
    'reservations' => [
        'label' => 'Reservations',
        'table' => 'Reservations',
        'description' => 'Delete one reservation by ClassID and UserID.',
        'keys' => [
            'ClassID' => 'Class ID',
            'UserID' => 'User ID'
        ]
    ],
    'equipment_reservations' => [
        'label' => 'Equipment_Reservations',
        'table' => 'Equipment_Reservations',
        'description' => 'Delete one equipment reservation by ClassID and EquipmentID.',
        'keys' => [
            'ClassID' => 'Class ID',
            'EquipmentID' => 'Equipment ID'
        ]
    ]
];

$statusType = '';
$statusMessage = '';
$previewType = '';
$previewMessage = '';
$previewImpact = [];

// Dependency map used for dry-run impact preview; each binding maps target keys to related table filters.
$impactMap = [
    'users' => [
        ['label' => 'UserInfo', 'table' => 'UserInfo', 'bindings' => ['UserID' => 'UserID']],
        ['label' => 'Admins', 'table' => 'Admins', 'bindings' => ['UserID' => 'UserID']],
        ['label' => 'Instructors', 'table' => 'Instructors', 'bindings' => ['UserID' => 'UserID']],
        ['label' => 'FacilityManagers', 'table' => 'FacilityManagers', 'bindings' => ['UserID' => 'UserID']],
        ['label' => 'Reservations', 'table' => 'Reservations', 'bindings' => ['UserID' => 'UserID']],
        ['label' => 'Reservation_History', 'table' => 'Reservation_History', 'bindings' => ['UserID' => 'UserID']]
    ],
    'instructors' => [
        ['label' => 'Classes (by InstructID)', 'table' => 'Classes', 'bindings' => ['InstructID' => 'InstructID']]
    ],
    'facilities' => [
        ['label' => 'FacilityManagers', 'table' => 'FacilityManagers', 'bindings' => ['FacilityID' => 'FacilityID']],
        ['label' => 'FacilityRooms', 'table' => 'FacilityRooms', 'bindings' => ['FacilityID' => 'FacilityID']],
        ['label' => 'Classes', 'table' => 'Classes', 'bindings' => ['FacilityID' => 'FacilityID']],
        ['label' => 'Equipment', 'table' => 'Equipment', 'bindings' => ['FacilityID' => 'FacilityID']]
    ],
    'facility_rooms' => [
        ['label' => 'Classes', 'table' => 'Classes', 'bindings' => ['FacilityRoomID' => 'FacilityRoomID', 'FacilityID' => 'FacilityID']]
    ],
    'classes' => [
        ['label' => 'Reservations', 'table' => 'Reservations', 'bindings' => ['ClassID' => 'ClassID']],
        ['label' => 'Equipment_Reservations', 'table' => 'Equipment_Reservations', 'bindings' => ['ClassID' => 'ClassID']]
    ],
    'equipment' => [
        ['label' => 'Equipment_Reservations', 'table' => 'Equipment_Reservations', 'bindings' => ['EquipmentID' => 'EquipmentID']]
    ]
];

function audit_admin_delete_action($conn, $adminUserId, $targetKey, $targetTable, $keyData, $impactData, $actionType, $status, $message) {
    // Store key and impact payloads as JSON so we keep a complete immutable audit event.
    $keyJson = json_encode($keyData, JSON_UNESCAPED_SLASHES);
    $impactJson = $impactData === null ? null : json_encode($impactData, JSON_UNESCAPED_SLASHES);
    $sql = "INSERT INTO Admin_Delete_Audit (AdminUserID, TargetKey, TargetTable, KeyJson, ImpactJson, ActionType, Status, Message)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return;
    }
    $stmt->bind_param(
        "isssssss",
        $adminUserId,
        $targetKey,
        $targetTable,
        $keyJson,
        $impactJson,
        $actionType,
        $status,
        $message
    );
    $stmt->execute();
    $stmt->close();
}

function build_dependency_impact($conn, $targetKey, $targetValues, $impactMap) {
    if (!isset($impactMap[$targetKey])) {
        return [];
    }

    $impactRows = [];
    // For each related table, compute how many rows would likely be affected by deleting this record.
    foreach ($impactMap[$targetKey] as $dep) {
        $whereParts = [];
        $types = '';
        $values = [];

        foreach ($dep['bindings'] as $depColumn => $sourceKey) {
            if (!isset($targetValues[$sourceKey])) {
                continue 2;
            }
            $whereParts[] = $depColumn . ' = ?';
            $types .= 'i';
            $values[] = (int)$targetValues[$sourceKey];
        }

        $sql = 'SELECT COUNT(*) AS cnt FROM ' . $dep['table'] . ' WHERE ' . implode(' AND ', $whereParts);
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        $impactRows[] = [
            'label' => $dep['label'],
            'table' => $dep['table'],
            'count' => (int)($row['cnt'] ?? 0)
        ];
    }

    return $impactRows;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['delete_target']) || isset($_POST['preview_target']))) {
    // Two modes share one validation path: preview (safe dry-run) and delete (destructive).
    $actionType = isset($_POST['preview_target']) ? 'preview' : 'delete';
    $targetKey = isset($_POST['target']) ? trim($_POST['target']) : '';

    if (!isset($deleteTargets[$targetKey])) {
        if ($actionType === 'preview') {
            $previewType = 'error';
            $previewMessage = 'Invalid preview target.';
        } else {
            $statusType = 'error';
            $statusMessage = 'Invalid delete target.';
        }
    } else {
        $target = $deleteTargets[$targetKey];
        $whereParts = [];
        $values = [];
        $types = '';
        $inputErrors = [];
        $targetValues = [];

        foreach ($target['keys'] as $column => $label) {
            $raw = isset($_POST[$column]) ? trim((string)$_POST[$column]) : '';
            if ($raw === '' || !ctype_digit($raw)) {
                $inputErrors[] = $label . ' must be a positive integer.';
                continue;
            }

            $whereParts[] = $column . ' = ?';
            $types .= 'i';
            $parsedValue = (int)$raw;
            $values[] = $parsedValue;
            $targetValues[$column] = $parsedValue;
        }

        if (!empty($inputErrors)) {
            $msg = implode(' ', $inputErrors);
            if ($actionType === 'preview') {
                $previewType = 'error';
                $previewMessage = $msg;
            } else {
                $statusType = 'error';
                $statusMessage = $msg;
            }

            audit_admin_delete_action($conn, $adminUserId, $targetKey, $target['table'], $targetValues, null, $actionType, 'error', $msg);
        } else {
            $whereClause = implode(' AND ', $whereParts);

            $checkSql = 'SELECT COUNT(*) AS cnt FROM ' . $target['table'] . ' WHERE ' . $whereClause;
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param($types, ...$values);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $countRow = $checkResult->fetch_assoc();
            $matchCount = (int)$countRow['cnt'];
            $checkStmt->close();

            // Build impact once so both preview mode and delete mode can display/log the same dependency context.
            $previewImpact = build_dependency_impact($conn, $targetKey, $targetValues, $impactMap);

            if ($actionType === 'preview') {
                // Preview returns what would happen without applying any mutation.
                if ($matchCount === 0) {
                    $previewType = 'error';
                    $previewMessage = 'Preview found no matching row with the provided identifiers.';
                } elseif ($matchCount > 1) {
                    $previewType = 'error';
                    $previewMessage = 'Preview blocked: multiple rows match this identifier. Use a more specific key set.';
                } else {
                    $previewType = 'success';
                    $previewMessage = 'Preview ready: 1 target row found. Review impacted related rows below.';
                }

                audit_admin_delete_action($conn, $adminUserId, $targetKey, $target['table'], $targetValues, $previewImpact, 'preview', $previewType, $previewMessage);
            } elseif ($matchCount === 0) {
                $statusType = 'error';
                $statusMessage = 'No matching row was found to delete.';
                audit_admin_delete_action($conn, $adminUserId, $targetKey, $target['table'], $targetValues, $previewImpact, 'delete', 'error', $statusMessage);
            } elseif ($matchCount > 1) {
                $statusType = 'error';
                $statusMessage = 'Delete blocked: multiple rows match this identifier. Use a more specific key set.';
                audit_admin_delete_action($conn, $adminUserId, $targetKey, $target['table'], $targetValues, $previewImpact, 'delete', 'error', $statusMessage);
            } else {
                // Final guardrails passed: apply a single-row delete and record outcome in audit table.
                $deleteSql = 'DELETE FROM ' . $target['table'] . ' WHERE ' . $whereClause . ' LIMIT 1';
                $deleteStmt = $conn->prepare($deleteSql);
                $deleteStmt->bind_param($types, ...$values);

                if ($deleteStmt->execute()) {
                    $statusType = 'success';
                    $statusMessage = 'Deleted 1 row from ' . $target['label'] . '.';
                    audit_admin_delete_action($conn, $adminUserId, $targetKey, $target['table'], $targetValues, $previewImpact, 'delete', 'success', $statusMessage);
                } else {
                    $statusType = 'error';
                    $statusMessage = 'Delete failed: ' . $conn->error;
                    audit_admin_delete_action($conn, $adminUserId, $targetKey, $target['table'], $targetValues, $previewImpact, 'delete', 'error', $statusMessage);
                }

                $deleteStmt->close();
            }
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Delete Assets - FitAustin</title>
    <style>
        :root {
            --bg1: #07131f;
            --bg2: #10253a;
            --card: #102942;
            --text: #e8f1fb;
            --muted: #a6bdd4;
            --accent: #f59e0b;
            --danger: #dc2626;
            --ok: #16a34a;
            --border: rgba(255, 255, 255, 0.14);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            background: radial-gradient(circle at top right, #1f4f77 0%, var(--bg1) 45%, #040b12 100%);
            min-height: 100vh;
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 28px;
            border-bottom: 1px solid var(--border);
            background: rgba(3, 10, 18, 0.72);
            backdrop-filter: blur(6px);
        }

        .logo {
            color: var(--text);
            text-decoration: none;
            font-size: 1.35rem;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .back-link {
            color: #0b1020;
            background: #f8fafc;
            text-decoration: none;
            border-radius: 8px;
            padding: 10px 14px;
            font-weight: 600;
        }

        main {
            max-width: 1200px;
            margin: 28px auto;
            padding: 0 20px 30px;
        }

        .hero {
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 20px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0.01));
            margin-bottom: 18px;
        }

        .hero h1 {
            margin-top: 0;
            margin-bottom: 10px;
            font-size: 1.8rem;
        }

        .hero p {
            margin: 0;
            color: var(--muted);
            line-height: 1.55;
        }

        .status {
            border-radius: 10px;
            padding: 12px 14px;
            margin: 14px 0 20px;
            border: 1px solid transparent;
            font-weight: 600;
        }

        .status.success {
            background: rgba(22, 163, 74, 0.2);
            border-color: rgba(34, 197, 94, 0.6);
            color: #dcfce7;
        }

        .status.error {
            background: rgba(220, 38, 38, 0.2);
            border-color: rgba(248, 113, 113, 0.5);
            color: #fee2e2;
        }

        .status.preview {
            background: rgba(14, 116, 144, 0.2);
            border-color: rgba(56, 189, 248, 0.45);
            color: #d5f3ff;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));
            gap: 14px;
        }

        .card {
            border: 1px solid var(--border);
            border-radius: 12px;
            background: rgba(8, 22, 36, 0.88);
            padding: 14px;
        }

        .card h2 {
            margin: 0 0 6px;
            font-size: 1.15rem;
        }

        .card p {
            margin: 0 0 14px;
            color: var(--muted);
            min-height: 38px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 10px;
        }

        .field label {
            font-size: 0.88rem;
            color: #d1e0ee;
        }

        .field input {
            border: 1px solid var(--border);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text);
            border-radius: 8px;
            padding: 10px;
            outline: none;
        }

        .field input:focus {
            border-color: #63b3ed;
            box-shadow: 0 0 0 2px rgba(99, 179, 237, 0.25);
        }

        .delete-btn {
            width: 100%;
            border: none;
            border-radius: 8px;
            padding: 10px 12px;
            font-weight: 700;
            color: white;
            background: linear-gradient(135deg, #ef4444, #b91c1c);
            cursor: pointer;
        }

        .delete-btn:hover {
            filter: brightness(1.06);
        }

        .preview-btn {
            width: 100%;
            border: 1px solid rgba(125, 211, 252, 0.5);
            border-radius: 8px;
            padding: 10px 12px;
            font-weight: 700;
            color: #e0f2fe;
            background: linear-gradient(135deg, #0369a1, #075985);
            cursor: pointer;
            margin-bottom: 8px;
        }

        .preview-btn:hover {
            filter: brightness(1.05);
        }

        .impact-box {
            margin: 12px 0 18px;
            border: 1px solid rgba(56, 189, 248, 0.45);
            border-radius: 12px;
            padding: 12px 14px;
            background: rgba(3, 105, 161, 0.12);
        }

        .impact-box h3 {
            margin: 0 0 8px;
            font-size: 1.05rem;
        }

        .impact-list {
            margin: 0;
            padding-left: 18px;
            color: #d5f3ff;
        }

        .db-note {
            margin-top: 18px;
            border: 1px solid rgba(245, 158, 11, 0.5);
            border-radius: 12px;
            padding: 14px;
            background: rgba(245, 158, 11, 0.11);
            color: #ffedc2;
        }

        @media (max-width: 760px) {
            header {
                flex-direction: column;
                gap: 10px;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <header>
        <a class="logo" href="profile_dual.php">FitAustin Admin</a>
        <a class="back-link" href="unified_admin.php">Back To Unified Admin</a>
    </header>

    <main>
        <section class="hero">
            <h1>Admin Delete Assets</h1>
            <p>
                This page is intentionally separate and admin-only. Each delete action requires exact key values,
                and deletion is blocked if more than one row matches.
            </p>
        </section>

        <?php if ($statusType !== '' && $statusMessage !== ''): ?>
            <div class="status <?php echo htmlspecialchars($statusType); ?>">
                <?php echo htmlspecialchars($statusMessage); ?>
            </div>
        <?php endif; ?>

        <?php if ($previewType !== '' && $previewMessage !== ''): ?>
            <div class="status preview <?php echo htmlspecialchars($previewType === 'error' ? 'error' : ''); ?>">
                <?php echo htmlspecialchars($previewMessage); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($previewImpact)): ?>
            <section class="impact-box">
                <h3>Potential Dependent Row Impact</h3>
                <!-- Preview-only dependency summary to help admins avoid accidental cascades. -->
                <ul class="impact-list">
                    <?php foreach ($previewImpact as $impact): ?>
                        <li><?php echo htmlspecialchars($impact['label']); ?>: <?php echo (int)$impact['count']; ?> matching row(s)</li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <section class="grid">
            <?php foreach ($deleteTargets as $targetKey => $target): ?>
                <article class="card">
                    <h2><?php echo htmlspecialchars($target['label']); ?></h2>
                    <p><?php echo htmlspecialchars($target['description']); ?></p>
                    <form method="POST" action="admin_delete_assets.php">
                        <input type="hidden" name="target" value="<?php echo htmlspecialchars($targetKey); ?>">

                        <?php foreach ($target['keys'] as $column => $label): ?>
                            <div class="field">
                                <label for="<?php echo htmlspecialchars($targetKey . '_' . $column); ?>"><?php echo htmlspecialchars($label); ?></label>
                                <input
                                    id="<?php echo htmlspecialchars($targetKey . '_' . $column); ?>"
                                    type="number"
                                    min="0"
                                    step="1"
                                    name="<?php echo htmlspecialchars($column); ?>"
                                    required
                                >
                            </div>
                        <?php endforeach; ?>

                        <!-- Preview first, then explicitly confirm delete. -->
                        <button class="preview-btn" type="submit" name="preview_target" value="1">Preview Delete Impact</button>
                        <button class="delete-btn" type="submit" name="delete_target" value="1" onclick="return confirm('Delete this row from <?php echo htmlspecialchars($target['label']); ?>? This cannot be undone.');">Delete 1 Row</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </section>

        <section class="db-note">
            DB coordination note: before broad production use, align with Vinny on cascade strategy and FK behavior
            (for example, deleting Users that still have Reservations, or Facilities that still have Classes).
            This page is the safe UI shell; DB policy should be finalized together.
        </section>
    </main>
</body>
</html>
