<?php
require_once 'session_config.php'; // This replaces your old session_start()

include 'auth.php';
require_user_ids(); // Ensure Admin access

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die('Failed to load .env file');
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die('DB Connection failed: ' . $conn->connect_error);
}

$statusType = '';
$statusMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deactivate_asset'])) {
    $assetType = $_POST['asset_type'] ?? '';
    $assetId = (int)($_POST['asset_id'] ?? 0);

    // Soft deletion logic mapping
    $targets = [
        'user' => [
            'table' => 'Users',
            'id_col' => 'UserID',
            'label' => 'User'
        ],
        'staff' => [
            'table' => 'Instructors',
            'id_col' => 'InstructID',
            'label' => 'Staff'
        ],
        'manager' => [ // Added Facility Manager target
            'table' => 'FacilityManagers',
            'id_col' => 'FacilityManagerID',
            'label' => 'Facility Manager'
        ],
        'equipment' => [
            'table' => 'Equipment',
            'id_col' => 'EquipmentID',
            'label' => 'Equipment'
        ]
    ];

    if ($assetId > 0 && isset($targets[$assetType])) {
        $target = $targets[$assetType];
        $sql = "UPDATE {$target['table']} SET Status = 'deactivated' WHERE {$target['id_col']} = ? AND Status = 'active' LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $assetId);
        $stmt->execute();

        if ($conn->affected_rows > 0) {
            $statusType = 'success';
            $statusMessage = $target['label'] . ' soft-deactivated successfully.';
        } else {
            $statusType = 'error';
            $statusMessage = 'No active record found for that ID.';
        }
        $stmt->close();
    } else {
        $statusType = 'error';
        $statusMessage = 'Invalid asset type or ID.';
    }
}

// Data retrieval for snapshots
$users = $conn->query("SELECT UserID, First_Name, Last_Name, Email, Status FROM Users ORDER BY UserID DESC LIMIT 20");

$staff = $conn->query("SELECT i.InstructID, i.UserID, i.Profession, i.Status, u.First_Name, u.Last_Name
                        FROM Instructors i
                        LEFT JOIN Users u ON u.UserID = i.UserID
                        ORDER BY i.InstructID DESC LIMIT 20");

// Added Retrieval for Facility Managers
$managers = $conn->query("SELECT fm.FacilityManagerID, fm.UserID, fm.FacilityID, fm.Status, u.First_Name, u.Last_Name
                            FROM FacilityManagers fm
                            LEFT JOIN Users u ON u.UserID = fm.UserID
                            ORDER BY fm.FacilityManagerID DESC LIMIT 20");

$equipment = $conn->query("SELECT EquipmentID, FacilityID, Equipment_Name, Amount, Status
                            FROM Equipment
                            ORDER BY EquipmentID DESC LIMIT 20");

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asset Control - FitAustin Admin</title>
    <link rel="stylesheet" href="home_page_styles.css">
    <style>
        :root {
            --glass: rgba(255, 255, 255, 0.03);
            --glass-border: rgba(255, 255, 255, 0.08);
            --accent-blue: #38bdf8;
            --deep-bg: #020617;
        }

        body { 
            font-family: 'Inter', system-ui, -apple-system, sans-serif; 
            background: var(--deep-bg); 
            color: #f1f5f9; 
            margin: 0; 
            padding: 30px;
            line-height: 1.5;
        }

        .container { max-width: 1200px; margin: 0 auto; position: relative; z-index: 2; }

        .glass-panel { 
            background: var(--glass); 
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--glass-border); 
            border-radius: 24px; 
            padding: 32px; 
            margin-bottom: 24px; 
            box-shadow: 0 10px 40px rgba(0,0,0,0.4);
        }

        h2 { 
            font-size: 1.75rem; 
            font-weight: 700; 
            margin-top: 0; 
            background: linear-gradient(to right, #fff, var(--accent-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.03em;
        }

        h3 { font-size: 1.1rem; margin-top: 0; color: rgba(255,255,255,0.9); font-weight: 600; }
        .description { color: rgba(255,255,255,0.5); font-size: 0.95rem; margin-top: -10px; margin-bottom: 25px; }

        .control-row { display: flex; gap: 12px; flex-wrap: wrap; }

        select, input, .action-btn { 
            padding: 14px 18px; 
            border-radius: 14px; 
            border: 1px solid var(--glass-border); 
            background: rgba(0,0,0,0.4); 
            color: #fff; 
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }

        .action-btn { 
            cursor: pointer; 
            background: #fff; 
            color: var(--deep-bg); 
            border: none; 
            font-weight: 700; 
            padding-left: 30px; 
            padding-right: 30px;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255,255,255,0.2);
        }

        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { 
            text-align: left; 
            padding: 12px; 
            color: rgba(255,255,255,0.4); 
            font-size: 0.7rem; 
            text-transform: uppercase; 
            letter-spacing: 0.1em;
            border-bottom: 1px solid var(--glass-border);
        }
        td { padding: 16px 12px; border-bottom: 1px solid rgba(255,255,255,0.03); font-size: 0.9rem; }
        tr:hover td { background: rgba(255,255,255,0.01); }

        .badge { font-family: 'JetBrains Mono', monospace; color: var(--accent-blue); font-weight: 600; font-size: 0.85rem; }
        .pill { padding: 4px 10px; border-radius: 8px; font-size: 0.75rem; font-weight: 500; background: rgba(255,255,255,0.06); color: rgba(255,255,255,0.7); border: 1px solid var(--glass-border); }
        
        .status-msg { padding: 16px; border-radius: 16px; margin-bottom: 24px; font-weight: 500; font-size: 0.95rem; }
        .status-msg.success { background: rgba(34, 197, 94, 0.1); border: 1px solid rgba(34, 197, 94, 0.3); color: #4ade80; }
        .status-msg.error { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); color: #f87171; }

        .orb { position: fixed; width: 400px; height: 400px; border-radius: 50%; filter: blur(120px); opacity: 0.15; z-index: 1; pointer-events: none; }
        .orb-1 { background: var(--accent-blue); top: -100px; right: -100px; }
        .orb-2 { background: #818cf8; bottom: -100px; left: -100px; }
    </style>
</head>
<body>
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>

    <div class="container">
        <div class="glass-panel">
            <h2>Soft Delete Assets</h2>
            <p class="description">Securely deactivate system entities. Associated historical data remains intact for reporting.</p>

            <?php if ($statusMessage): ?>
                <div class="status-msg <?php echo $statusType; ?>">
                    <?php echo ($statusType === 'success' ? '✓ ' : '⚠ ') . htmlspecialchars($statusMessage); ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="control-row" onsubmit="return confirm('Confirm soft-deactivation? This action updates the record status to inactive.');">
                <select name="asset_type" required>
                    <option value="">Category</option>
                    <option value="user">User Account</option>
                    <option value="staff">Staff/Instructor</option>
                    <option value="manager">Facility Manager</option> <option value="equipment">Equipment Item</option>
                </select>
                <input type="number" name="asset_id" placeholder="Entity ID" required min="1">
                <button type="submit" name="deactivate_asset" class="action-btn">Deactivate Asset</button>
            </form>
        </div>

        <div class="glass-panel">
            <h3>Facility Managers</h3> <div class="table-container">
                <table>
                    <thead><tr><th>FM-ID</th><th>UID</th><th>FAC-ID</th><th>Name</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if ($managers): while ($r = $managers->fetch_assoc()): ?>
                        <tr>
                            <td class="badge"><?php echo (int)$r['FacilityManagerID']; ?></td>
                            <td class="badge">#<?php echo (int)$r['UserID']; ?></td>
                            <td class="badge">#<?php echo (int)$r['FacilityID']; ?></td>
                            <td style="font-weight:500;"><?php echo htmlspecialchars(trim(($r['First_Name'] ?? '') . ' ' . ($r['Last_Name'] ?? ''))); ?></td>
                            <td><span class="pill"><?php echo htmlspecialchars($r['Status']); ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="glass-panel">
            <h3>Recent Users</h3>
            <div class="table-container">
                <table>
                    <thead><tr><th>UID</th><th>Name</th><th>Email</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if ($users): while ($r = $users->fetch_assoc()): ?>
                        <tr>
                            <td class="badge">#<?php echo (int)$r['UserID']; ?></td>
                            <td style="font-weight:500;"><?php echo htmlspecialchars(trim($r['First_Name'] . ' ' . $r['Last_Name'])); ?></td>
                            <td style="color:rgba(255,255,255,0.6);"><?php echo htmlspecialchars($r['Email']); ?></td>
                            <td><span class="pill"><?php echo htmlspecialchars($r['Status']); ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="glass-panel">
            <h3>Staff & Instructors</h3>
            <div class="table-container">
                <table>
                    <thead><tr><th>INS-ID</th><th>UID</th><th>Name</th><th>Role</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if ($staff): while ($r = $staff->fetch_assoc()): ?>
                        <tr>
                            <td class="badge"><?php echo (int)$r['InstructID']; ?></td>
                            <td class="badge">#<?php echo (int)$r['UserID']; ?></td>
                            <td><?php echo htmlspecialchars(trim(($r['First_Name'] ?? '') . ' ' . ($r['Last_Name'] ?? ''))); ?></td>
                            <td><?php echo htmlspecialchars($r['Profession']); ?></td>
                            <td><span class="pill"><?php echo htmlspecialchars($r['Status']); ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="glass-panel">
            <h3>Inventory & Equipment</h3>
            <div class="table-container">
                <table>
                    <thead><tr><th>EQ-ID</th><th>FAC-ID</th><th>Asset Name</th><th>Qty</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if ($equipment): while ($r = $equipment->fetch_assoc()): ?>
                        <tr>
                            <td class="badge"><?php echo (int)$r['EquipmentID']; ?></td>
                            <td class="badge">#<?php echo (int)$r['FacilityID']; ?></td>
                            <td><?php echo htmlspecialchars($r['Equipment_Name']); ?></td>
                            <td><?php echo (int)$r['Amount']; ?></td>
                            <td><span class="pill"><?php echo htmlspecialchars($r['Status']); ?></span></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
