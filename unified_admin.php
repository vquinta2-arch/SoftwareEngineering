<?php
require_once 'session_config.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

include 'auth.php';
require_user_ids();

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die('Failed to load .env file');
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die('DB Connection failed: ' . $conn->connect_error);
}

// Ensure audit table exists so the audit tab works even before any delete action is executed.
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

// Overview cards pull fast aggregate metrics to give admins an at-a-glance snapshot.
$metrics = [
    'users' => 0,
    'upcoming_reservations' => 0,
    'classes' => 0,
    'facilities' => 0
];

$metricsSql = [
    'users' => 'SELECT COUNT(*) AS cnt FROM Users',
    'upcoming_reservations' => "SELECT COUNT(*) AS cnt
                               FROM Reservations r
                               INNER JOIN Classes c ON r.ClassID = c.ClassID
                               WHERE TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()",
    'classes' => 'SELECT COUNT(*) AS cnt FROM Classes',
    'facilities' => 'SELECT COUNT(*) AS cnt FROM Facilities'
];

foreach ($metricsSql as $key => $sql) {
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $metrics[$key] = (int)($row['cnt'] ?? 0);
    }
}

// Audit tab shows the most recent preview/delete events from the admin delete workflow.
$auditRows = [];
$auditSql = "SELECT AdminUserID, TargetTable, ActionType, Status, Message, CreatedAt
             FROM Admin_Delete_Audit
             ORDER BY AuditID DESC
             LIMIT 15";
$auditResult = $conn->query($auditSql);
if ($auditResult) {
    while ($row = $auditResult->fetch_assoc()) {
        $auditRows[] = $row;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unified Admin - FitAustin</title>
    <style>
        :root {
            --bg: #041623;
            --surface: #0c2438;
            --surface2: #12344f;
            --text: #e7f0fa;
            --muted: #a9bfd4;
            --line: rgba(255, 255, 255, 0.15);
            --blue: #38bdf8;
            --orange: #fb923c;
            --green: #22c55e;
            --red: #ef4444;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            color: var(--text);
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background: radial-gradient(circle at 20% 10%, #1d4f73 0%, var(--bg) 40%, #030b13 100%);
            min-height: 100vh;
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 24px;
            border-bottom: 1px solid var(--line);
            background: rgba(3, 10, 18, 0.75);
            position: sticky;
            top: 0;
            backdrop-filter: blur(6px);
            z-index: 10;
        }

        .brand {
            font-weight: 800;
            letter-spacing: 0.4px;
            font-size: 1.2rem;
        }

        .header-links {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .pill-link {
            text-decoration: none;
            color: #0b1220;
            background: #f8fafc;
            border-radius: 999px;
            padding: 9px 14px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        main {
            max-width: 1280px;
            margin: 22px auto;
            padding: 0 16px 28px;
        }

        .tabs {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .tab-btn {
            border: 1px solid var(--line);
            background: rgba(12, 36, 56, 0.78);
            color: var(--text);
            border-radius: 10px;
            padding: 10px 14px;
            cursor: pointer;
            font-weight: 700;
        }

        .tab-btn.active {
            background: linear-gradient(135deg, #0ea5e9, #0369a1);
            border-color: rgba(56, 189, 248, 0.65);
        }

        .panel {
            display: none;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 16px;
            background: rgba(12, 36, 56, 0.82);
        }

        .panel.active {
            display: block;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px;
            margin-bottom: 12px;
        }

        .stat {
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 12px;
            background: rgba(18, 52, 79, 0.75);
        }

        .stat h3 {
            margin: 0;
            font-size: 1.6rem;
        }

        .stat p {
            margin: 4px 0 0;
            color: var(--muted);
        }

        .actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }

        .action-link {
            text-decoration: none;
            color: var(--text);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 12px;
            font-weight: 700;
            background: rgba(18, 52, 79, 0.7);
        }

        .action-link.delete {
            border-color: rgba(251, 146, 60, 0.55);
            background: rgba(251, 146, 60, 0.18);
        }

        .iframe-wrap {
            margin-top: 10px;
            border: 1px solid var(--line);
            border-radius: 12px;
            overflow: hidden;
            background: #0b1f30;
        }

        iframe {
            width: 100%;
            min-height: 620px;
            border: none;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        th, td {
            border-bottom: 1px solid var(--line);
            padding: 8px;
            text-align: left;
            font-size: 0.92rem;
        }

        th { color: #d4e7f8; }
        td { color: #dce9f6; }

        .status-pill {
            display: inline-block;
            border-radius: 999px;
            padding: 3px 10px;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .status-success { background: rgba(34, 197, 94, 0.2); color: #bbf7d0; }
        .status-error { background: rgba(239, 68, 68, 0.2); color: #fecaca; }
        .status-preview { background: rgba(56, 189, 248, 0.2); color: #bae6fd; }

        .muted { color: var(--muted); }

        @media (max-width: 760px) {
            header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            iframe { min-height: 540px; }
        }
    </style>
</head>
<body>
    <?php include 'nav_header.php'; ?>

    <main>
        <!-- Tab containers implement the unified admin route while preserving existing page behavior. -->
        <div class="tabs">
            <button class="tab-btn active" data-tab="overview">Overview</button>
            <button class="tab-btn" data-tab="analytics">Analytics</button>
            <button class="tab-btn" data-tab="reservations">Reservations</button>
            <button class="tab-btn" data-tab="users">Users</button>
            <button class="tab-btn" data-tab="delete">Delete Assets</button>
            <button class="tab-btn" data-tab="audit">Delete Audit</button>
        </div>

        <section id="tab-overview" class="panel active">
            <h2>Admin Overview</h2>
            <p class="muted">Centralized access for class management, user management, reservations, and destructive actions.</p>
            <div class="stats">
                <div class="stat"><h3><?php echo $metrics['users']; ?></h3><p>Total Users</p></div>
                <div class="stat"><h3><?php echo $metrics['upcoming_reservations']; ?></h3><p>Upcoming Reservations</p></div>
                <div class="stat"><h3><?php echo $metrics['classes']; ?></h3><p>Total Classes</p></div>
                <div class="stat"><h3><?php echo $metrics['facilities']; ?></h3><p>Total Facilities</p></div>
            </div>
            <div class="actions">
                <a class="action-link" href="create_class.php">Create Class</a>
                <a class="action-link" href="inventory_page.php">Class Inventory</a>
                <a class="action-link" href="view_all_reservations.php">View All Reservations</a>
                <a class="action-link" href="view_all_users.php">View All Users</a>
                <a class="action-link delete" href="admin_delete_assets.php">Delete Assets (Separate Page)</a>
            </div>
        </section>

        <section id="tab-analytics" class="panel">
            <!-- Analytics dashboard embedded as a container; auth is enforced by admin_analytics.php itself. -->
            <h2>Analytics Dashboard</h2>
            <p class="muted">Key metrics for all-time and current-month activity.</p>
            <div class="iframe-wrap">
                <iframe src="admin_analytics.php" title="Admin Analytics" style="min-height:900px;"></iframe>
            </div>
        </section>

        <section id="tab-reservations" class="panel">
            <!-- Existing reservations page embedded as a container in unified admin. -->
            <h2>Reservations Container</h2>
            <p class="muted">Embedded reservations management view for quick admin operations.</p>
            <div class="iframe-wrap">
                <iframe src="view_all_reservations.php" title="All Reservations"></iframe>
            </div>
        </section>

        <section id="tab-users" class="panel">
            <!-- Existing users page embedded as a container in unified admin. -->
            <h2>Users Container</h2>
            <p class="muted">Embedded users analytics and management view.</p>
            <div class="iframe-wrap">
                <iframe src="view_all_users.php" title="All Users"></iframe>
            </div>
        </section>

        <section id="tab-delete" class="panel">
            <!-- Delete stays a dedicated page by request; this tab provides access and an embedded view. -->
            <h2>Delete Assets Container</h2>
            <p class="muted">This remains a dedicated separate page by design, with impact preview and confirmed delete actions.</p>
            <div class="actions">
                <a class="action-link delete" href="admin_delete_assets.php">Open Delete Assets Page</a>
            </div>
            <div class="iframe-wrap">
                <iframe src="admin_delete_assets.php" title="Admin Delete Assets"></iframe>
            </div>
        </section>

        <section id="tab-audit" class="panel">
            <!-- Lightweight audit viewer for recent destructive/preview activity. -->
            <h2>Delete Audit Trail</h2>
            <p class="muted">Recent preview/delete attempts recorded from the delete tool.</p>
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Admin UserID</th>
                        <th>Target</th>
                        <th>Action</th>
                        <th>Status</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($auditRows)): ?>
                        <tr>
                            <td colspan="6">No audit entries yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($auditRows as $row): ?>
                            <?php
                                $status = strtolower((string)$row['Status']);
                                $statusClass = 'status-preview';
                                if ($status === 'success') {
                                    $statusClass = 'status-success';
                                } elseif ($status === 'error') {
                                    $statusClass = 'status-error';
                                }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)$row['CreatedAt']); ?></td>
                                <td><?php echo (int)$row['AdminUserID']; ?></td>
                                <td><?php echo htmlspecialchars((string)$row['TargetTable']); ?></td>
                                <td><?php echo htmlspecialchars((string)$row['ActionType']); ?></td>
                                <td><span class="status-pill <?php echo $statusClass; ?>"><?php echo htmlspecialchars((string)$row['Status']); ?></span></td>
                                <td><?php echo htmlspecialchars((string)$row['Message']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    </main>

    <script>
        // Simple client-side tab switcher; no reload required when moving across admin containers.
        const buttons = document.querySelectorAll('.tab-btn');
        const panels = document.querySelectorAll('.panel');

        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const tab = btn.getAttribute('data-tab');
                buttons.forEach((b) => b.classList.remove('active'));
                panels.forEach((p) => p.classList.remove('active'));
                btn.classList.add('active');
                const panel = document.getElementById('tab-' + tab);
                if (panel) {
                    panel.classList.add('active');
                }
            });
        });
    </script>
</body>
</html>
