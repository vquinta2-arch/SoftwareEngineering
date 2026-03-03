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
    $query = "SELECT r.UserID, u.First_Name, u.Last_Name, COUNT(r.UserID) AS total_reservations, u.Email
        FROM Users u
        LEFT JOIN Reservations r
           ON r.UserID = u.UserID
        GROUP BY u.UserID, u.First_Name, u.Last_Name
        ORDER BY total_reservations DESC;  -- optional ordering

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
