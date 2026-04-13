<?php
session_start();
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

$statusType = '';
$statusMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deactivate_asset'])) {
    $assetType = $_POST['asset_type'] ?? '';
    $assetId = (int)($_POST['asset_id'] ?? 0);

    // Soft deletion only flips status to deactivated so related records remain valid.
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

// Read-only snapshots for admin verification.
$users = $conn->query("SELECT UserID, First_Name, Last_Name, Email, Status FROM Users ORDER BY UserID DESC LIMIT 20");
$staff = $conn->query("SELECT i.InstructID, i.UserID, i.Profession, i.Status, u.First_Name, u.Last_Name
                       FROM Instructors i
                       LEFT JOIN Users u ON u.UserID = i.UserID
                       ORDER BY i.InstructID DESC LIMIT 20");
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
    <title>Admin Delete Assets - FitAustin</title>
    <style>
        body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; background: #061726; color: #e8f1fb; margin: 0; }
        .container { max-width: 1100px; margin: 24px auto; padding: 0 16px 28px; }
        .panel { background: #0f2a40; border: 1px solid rgba(255,255,255,0.15); border-radius: 12px; padding: 16px; margin-bottom: 16px; }
        .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        select, input, button { padding: 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); background: #0a1f31; color: #e8f1fb; }
        button { cursor: pointer; background: #0ea5e9; border: none; font-weight: 700; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid rgba(255,255,255,0.12); font-size: 0.92rem; }
        .success { background: rgba(34, 197, 94, 0.15); border: 1px solid #22c55e; color: #bbf7d0; }
        .error { background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fecaca; }
        .muted { color: #aac0d6; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="container">
        <div class="panel">
            <h2>Soft Delete Assets</h2>
            <p class="muted">This page deactivates records without deleting them, preserving reservation and analytics integrity.</p>

            <?php if ($statusMessage): ?>
                <div class="panel <?php echo $statusType; ?>">
                    <?php echo htmlspecialchars($statusMessage); ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="row" onsubmit="return confirm('Soft-deactivate this record?');">
                <select name="asset_type" required>
                    <option value="">Select Asset Type</option>
                    <option value="user">User</option>
                    <option value="staff">Staff (Instructor)</option>
                    <option value="equipment">Equipment</option>
                </select>
                <input type="number" name="asset_id" placeholder="Asset ID" required min="1">
                <button type="submit" name="deactivate_asset">Soft Deactivate</button>
            </form>
        </div>

        <div class="panel">
            <h3>Recent Users</h3>
            <table>
                <thead><tr><th>UserID</th><th>Name</th><th>Email</th><th>Status</th></tr></thead>
                <tbody>
                <?php if ($users): while ($r = $users->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo (int)$r['UserID']; ?></td>
                        <td><?php echo htmlspecialchars(trim($r['First_Name'] . ' ' . $r['Last_Name'])); ?></td>
                        <td><?php echo htmlspecialchars($r['Email']); ?></td>
                        <td><?php echo htmlspecialchars($r['Status']); ?></td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="panel">
            <h3>Recent Staff (Instructors)</h3>
            <table>
                <thead><tr><th>InstructID</th><th>UserID</th><th>Name</th><th>Profession</th><th>Status</th></tr></thead>
                <tbody>
                <?php if ($staff): while ($r = $staff->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo (int)$r['InstructID']; ?></td>
                        <td><?php echo (int)$r['UserID']; ?></td>
                        <td><?php echo htmlspecialchars(trim(($r['First_Name'] ?? '') . ' ' . ($r['Last_Name'] ?? ''))); ?></td>
                        <td><?php echo htmlspecialchars($r['Profession']); ?></td>
                        <td><?php echo htmlspecialchars($r['Status']); ?></td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="panel">
            <h3>Recent Equipment</h3>
            <table>
                <thead><tr><th>EquipmentID</th><th>FacilityID</th><th>Name</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                <?php if ($equipment): while ($r = $equipment->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo (int)$r['EquipmentID']; ?></td>
                        <td><?php echo (int)$r['FacilityID']; ?></td>
                        <td><?php echo htmlspecialchars($r['Equipment_Name']); ?></td>
                        <td><?php echo (int)$r['Amount']; ?></td>
                        <td><?php echo htmlspecialchars($r['Status']); ?></td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
