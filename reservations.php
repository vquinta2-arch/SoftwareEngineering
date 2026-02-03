<?php
header('Content-Type: application/json');

session_start();
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load database credentials from .env
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    echo json_encode(['error' => 'Failed to load .env file']);
    exit;
}

$host = $env['DB_HOST'];
$dbusername = $env['DB_USER'];
$dbpassword = $env['DB_PASS'];
$dbname = $env['DB_NAME'];

// Connect to the database
$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);
if ($conn->connect_error) {
    echo json_encode(['error' => 'DB Connection failed: ' . $conn->connect_error]);
    exit;
}

// Fetch reservations joined with classes
$sql = "
    SELECT r.ClassID, r.UserID, c.title, c.Class_Date, c.Class_Start_Time
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    ORDER BY c.Class_Date, c.Class_Start_Time
";

$result = $conn->query($sql);

if (!$result) {
    echo json_encode(['error' => 'Query failed: ' . $conn->error]);
    $conn->close();
    exit;
}

// Prepare reservations array
$reservations = [];

while ($row = $result->fetch_assoc()) {
    $reservations[] = [
        'ClassID' => $row['ClassID'],
        'UserID' => $row['UserID'],
        'title' => $row['title'],
        'date' => $row['Class_Date'],
        'start_time' => $row['Class_Start_Time']
    ];
}

// Return JSON
echo json_encode($reservations);

// Close connection
$conn->close();
?>
