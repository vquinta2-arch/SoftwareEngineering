<?php
require_once 'session_config.php';

// Require authenticated user
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

include 'auth.php';

// Load database credentials
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die("Failed to load .env file");
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

$userId = (int) $_SESSION['user_id'];
$statusMessage = '';
$statusType = '';

// Handle Rating Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rate_class'])) {
    $classId = (int)$_POST['class_id'];
    $rating = (int)$_POST['rating'];

    try {
        $stmt = $conn->prepare("CALL RateReservation(?, ?, ?)");
        $stmt->bind_param("iii", $userId, $classId, $rating);
        if ($stmt->execute()) {
            $statusMessage = "Rating submitted successfully!";
            $statusType = "success";
        } else {
            $statusMessage = "Error submitting rating: " . $stmt->error;
            $statusType = "error";
        }
        $stmt->close();
    } catch (Exception $e) {
        $statusMessage = "Error: " . $e->getMessage();
        $statusType = "error";
    }
}

// Fetch Reservation History
// We check for the existence of ClassID and Rating columns first to avoid errors if SQL wasn't run yet
$history = [];
$checkCols = $conn->query("SHOW COLUMNS FROM Reservation_History LIKE 'ClassID'");
if ($checkCols->num_rows > 0) {
    $sql = "SELECT ClassID, Rating, Instructor_FName, Instructor_LName, 
                   Facility_Name, Class_Date, Class_Start_Time, Class_Title 
            FROM Reservation_History 
            WHERE UserID = ? 
            ORDER BY Class_Date DESC, Class_Start_Time DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $statusMessage = "Database migration required. Please run Add_Ratings_Feature.sql";
    $statusType = "error";
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservation History - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="home_page_styles.css">
    <style>
        .history-container {
            max-width: 1000px;
            margin: 120px auto 40px;
            padding: 20px;
        }
        .glass-panel {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            padding: 30px;
            color: white;
        }
        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .history-table th, .history-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .history-table th {
            color: var(--accent-blue, #38bdf8);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.85rem;
        }
        .status-pill {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        .status-active { background: rgba(74, 222, 128, 0.1); color: #4ade80; border: 1px solid #4ade80; }
        .status-deactivated { background: rgba(248, 113, 113, 0.1); color: #f87171; border: 1px solid #f87171; }
        
        .rating-stars { color: #fbbf24; }
        
        .rate-form { display: flex; gap: 8px; align-items: center; }
        .rate-select {
            background: rgba(0,0,0,0.3);
            border: 1px solid rgba(255,255,255,0.2);
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
        }
        .rate-btn {
            background: var(--primary-gradient, linear-gradient(135deg, #38bdf8, #818cf8));
            border: none;
            color: white;
            padding: 5px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.8rem;
        }
        .status-banner {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }
        .success { background: rgba(74, 222, 128, 0.2); border: 1px solid #4ade80; color: #4ade80; }
        .error { background: rgba(248, 113, 113, 0.2); border: 1px solid #f87171; color: #f87171; }
    </style>
</head>
<body>
    <?php include 'nav_header.php'; ?>

    <div class="history-container">
        <div class="glass-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h1><i class="fas fa-history"></i> Your <span class="gradient-text">Reservation History</span></h1>
                <a href="profile_dual.php" class="login-btn" style="text-decoration:none;">Back to Dashboard</a>
            </div>

            <?php if ($statusMessage): ?>
                <div class="status-banner <?php echo $statusType; ?>">
                    <?php echo htmlspecialchars($statusMessage); ?>
                </div>
            <?php endif; ?>

            <div style="overflow-x: auto;">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Class</th>
                            <th>Instructor</th>
                            <th>Date</th>
                            <th>Rating</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($history)): ?>
                            <tr><td colspan="4" style="text-align:center; padding: 40px; color: rgba(255,255,255,0.5);">No reservation history found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($history as $row): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['Class_Title']); ?></strong><br>
                                        <small style="color: rgba(255,255,255,0.5);"><?php echo htmlspecialchars($row['Facility_Name']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['Instructor_FName'] . ' ' . $row['Instructor_LName']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($row['Class_Date'])); ?></td>
                                    <td>
                                        <?php if ($row['Rating']): ?>
                                            <div class="rating-stars" style="margin-bottom: 8px;">
                                                <?php for($i=0; $i<$row['Rating']; $i++) echo '<i class="fas fa-star"></i>'; ?>
                                            </div>
                                        <?php endif; ?>
                                        <form method="POST" class="rate-form">
                                            <input type="hidden" name="class_id" value="<?php echo $row['ClassID']; ?>">
                                            <select name="rating" class="rate-select" required>
                                                <option value="">Rate...</option>
                                                <option value="5" <?php echo ($row['Rating'] == 5) ? 'selected' : ''; ?>>5 - Excellent</option>
                                                <option value="4" <?php echo ($row['Rating'] == 4) ? 'selected' : ''; ?>>4 - Very Good</option>
                                                <option value="3" <?php echo ($row['Rating'] == 3) ? 'selected' : ''; ?>>3 - Good</option>
                                                <option value="2" <?php echo ($row['Rating'] == 2) ? 'selected' : ''; ?>>2 - Fair</option>
                                                <option value="1" <?php echo ($row['Rating'] == 1) ? 'selected' : ''; ?>>1 - Poor</option>
                                            </select>
                                            <button type="submit" name="rate_class" class="rate-btn">
                                                <?php echo $row['Rating'] ? 'Update' : 'Submit'; ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
