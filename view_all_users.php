<?php
session_start();

// include 'auth.php';
// require_user_ids([1005]); // allow only these user IDs


ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load database credentials from .env
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    die("❌ Failed to load .env file");
}

$host = $env['DB_HOST'];
$dbusername = $env['DB_USER'];
$dbpassword = $env['DB_PASS'];
$dbname = $env['DB_NAME'];

// Connect to the database
$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);

if ($conn->connect_error) {
    die("❌ DB Connection failed: " . $conn->connect_error);
}

// Handle FETCH
if (isset($_GET['action']) && $_GET['action'] === 'fetch') {
    
    // Combine Date and Time into a single DATETIME for a precise comparison against NOW()
    // also compute days since the user registered, plus past/upcoming counts
    $query = "SELECT u.UserID,
                       u.First_Name,
                       u.Last_Name,
                       u.Email,
                       DATEDIFF(CURDATE(), u.Registration_Date) AS days_registered,
                       COUNT(r.UserID) AS total_reservations,
                       -- past: class date before now (or same day but start time earlier)
                       SUM(CASE WHEN h.Class_Date < CURDATE()
                                 OR (h.Class_Date = CURDATE() AND h.Class_Start_Time < CURTIME())
                                THEN 1 ELSE 0 END) AS past_reservations,
                       SUM(CASE WHEN h.Class_Date > CURDATE()
                                 OR (h.Class_Date = CURDATE() AND h.Class_Start_Time >= CURTIME())
                                THEN 1 ELSE 0 END) AS upcoming_reservations
        FROM Users u
        LEFT JOIN Reservations r
           ON r.UserID = u.UserID
        LEFT JOIN Reservation_History h
           ON r.UserID = h.UserID
        GROUP BY u.UserID, u.First_Name, u.Last_Name, u.Email, u.Registration_Date
        ORDER BY total_reservations DESC";  

    $result = $conn->query($query);
    
    $users = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($users);
    exit;
}


# Close connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View All Users - FitAustin</title>
    <link rel="stylesheet" href="view_all_users.css">
</head>
<body>
    <div class="gradient-bg"></div>

    <header>
        <a href="home_page.html" class="logo">FitAustin</a>
        <nav>
            <button class="back-btn" onclick="window.location.href='profile_dual.php'">← Back </button>
        </nav>
    </header>

    <div class="container">
        <h1>All Current Users</h1>
        
        <input type="text" id="userSearch" class="search-box" placeholder="Filter by email or user name...">

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>UserID</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Email</th>
                        <th>Days since registration</th>
                        <th>Total number of reservations</th>
                        <th>Past Reservations</th>
                        <th>Upcoming Reservations</th>
                    </tr>
                </thead>
                <tbody id="userTableBody">
                    </tbody>
            </table>
        </div>
    </div>

    <script src="view_all_users.js"></script>
</body>
</html>

