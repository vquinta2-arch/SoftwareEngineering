<?php
// reservations.php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
    die("❌ User not logged in");
}

// Load DB config
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    die("❌ Failed to load .env file");
}

$conn = new mysqli(
    $env['DB_HOST'],
    $env['DB_USER'],
    $env['DB_PASS'],
    $env['DB_NAME']
);

if ($conn->connect_error) {
    die("❌ DB connection failed: " . $conn->connect_error);
}

// Fetch upcoming classes for logged-in user
$stmt = $conn->prepare("
    SELECT 
        r.ReservationID,
        c.title,
        c.Class_Date,
        c.Class_Start_Time
    FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    WHERE r.UserID = ?
    ORDER BY c.Class_Date, c.Class_Start_Time
");

$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

$reservations = [];

while ($row = $result->fetch_assoc()) {
    // Format datetime nicely
    $row['FormattedDateTime'] = date(
        "M j, Y - g:i A",
        strtotime($row['Class_Date'] . ' ' . $row['Class_Start_Time'])
    );
    $reservations[] = $row;
}

$stmt->close();
$conn->close();

// Return the reservations array
return $reservations;
