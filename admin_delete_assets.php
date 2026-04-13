<?php
session_start();

include 'auth.php';
require_user_ids(); // Strict Admin Gate

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

$adminUserId = (int)($_SESSION['user_id'] ?? 0);

$overrideTargets = [
    'classes' => [
        'label' => 'Classes (Override)',
        'table' => 'Classes',
        'description' => 'Deactivate a class session. Requires documented reasoning.',
        'keys' => ['ClassID' => 'Class ID', 'FacilityID' => 'Facility ID']
    ],
    'reservations' => [
        'label' => 'Reservations (Override)',
        'table' => 'Reservations',
        'description' => 'Force-cancel a user reservation. Requires documented reasoning.',
        'keys' => ['ClassID' => 'Class ID', 'UserID' => 'User ID']
    ]
];

$statusType = '';
$statusMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['execute_override'])) {
    $targetKey = $_POST['target'] ?? '';
    $reason = trim($_POST['admin_reason'] ?? '');

    if (isset($overrideTargets[$targetKey])) {
        $target = $overrideTargets[$targetKey];
        if (strlen($reason) < 10) {
            $statusType = 'error';
            $statusMessage = 'Override Denied: Provide a detailed reason (min 10 chars).';
        } else {
            $whereParts = []; $values = []; $types = '';
            foreach ($target['keys'] as $col => $label) {
                $whereParts[] = "$col = ?";
                $types .= 'i';
                $values[] = (int)($_POST[$col] ?? 0);
            }
            $whereClause = implode(' AND ', $whereParts);

            $sql = "UPDATE {$target['table']} SET Status = 'deactivated', Cancel_Reason = ?, Cancelled_By_UserID = ?, Cancelled_At = NOW() WHERE $whereClause LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si" . $types, $reason, $adminUserId, ...$values);

            if ($stmt->execute() && $conn->affected_rows > 0) {
                $statusType = 'success';
                $statusMessage = "Override successful for Admin #$adminUserId.";
            } else {
                $statusType = 'error';
                $statusMessage = "Action failed: Record not found.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Overrides - FitAustin</title>
    <link rel="stylesheet" href="home_page_styles.css">
    <style>
        /* Custom overrides to handle the grid and forms within the Home Page aesthetic */
        .admin-main {
            position: relative;
            z-index: 1;
            padding: 120px 20px 60px;
            max-width: 1000px;
            margin: 0 auto;
        }

        .admin-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 30px;
            margin-top: 40px;
        }

        /* Using the same glassmorphism as feature-card */
        .admin-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 30px;
            border-radius: 20px;
            transition: transform 0.3s ease;
        }

        .admin-card h3 {
            margin-top: 0;
            color: #fff;
            font-size: 1.5rem;
        }

        .status-msg {
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 30px;
            text-align: center;
            font-weight: bold;
        }
        .status-msg.success { background: rgba(138, 75, 255, 0.2); color: #c084fc; border: 1px solid rgba(138, 75, 255, 0.4); }
        .status-msg.error { background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.4); }

        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-bottom: 8px;
            text-transform: uppercase;
        }

        .form-group input, .form-group textarea {
            width: 100%;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 12px;
            color: white;
            box-sizing: border-box;
        }

        .form-group textarea { height: 100px; resize: none; }

        /* Match the primary button style from home_page */
        .btn-submit {
            width: 100%;
            cursor: pointer;
            border: none;
            font-family: inherit;
        }
    </style>
</head>
<body>
    <div class="gradient-bg">
        <div class="orb orb1"></div>
        <div class="orb orb2"></div>
        <div class="orb orb3"></div>
    </div>

    <header>
        <div class="logo"><a href="home_page.php">FitAustin</a></div>
        <nav>
            <ul>
                <li><a href="home_page.php">Home</a></li>
                <li><button class="login-btn" onclick="window.location.href='profile_dual.php'">Dashboard</button></li>
            </ul>
        </nav>
    </header>

    <main class="admin-main">
        <section class="hero-content" style="text-align: center; margin-bottom: 40px;">
            <h1>System <span class="gradient-text">Overrides</span></h1>
            <p>Authorized Admin Access: <?php echo htmlspecialchars($adminUserId); ?></p>
        </section>

        <?php if ($statusMessage): ?>
            <div class="status-msg <?php echo $statusType; ?>">
                <?php echo htmlspecialchars($statusMessage); ?>
            </div>
        <?php endif; ?>

        <div class="admin-grid">
            <?php foreach ($overrideTargets as $key => $target): ?>
                <div class="admin-card">
                    <h3><?php echo $target['label']; ?></h3>
                    <p style="color: rgba(255,255,255,0.6); font-size: 0.9rem; margin-bottom: 20px;">
                        <?php echo $target['description']; ?>
                    </p>
                    
                    <form method="POST" onsubmit="return confirm('Execute this override?');">
                        <input type="hidden" name="target" value="<?php echo $key; ?>">
                        
                        <?php foreach ($target['keys'] as $col => $label): ?>
                            <div class="form-group">
                                <label><?php echo $label; ?></label>
                                <input type="number" name="<?php echo $col; ?>" required>
                            </div>
                        <?php endforeach; ?>

                        <div class="form-group">
                            <label>Justification</label>
                            <textarea name="admin_reason" required placeholder="Reason for cancellation..."></textarea>
                        </div>

                        <button type="submit" name="execute_override" class="btn btn-primary btn-submit">
                            Apply Override
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </main>

    <footer style="position: relative; margin-top: 50px;">
        <p>FitAustin Admin Portal | Austin, TX</p>
    </footer>
</body>
</html>
