<?php
header('Content-Type: application/json');

session_start();
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load database credentials from .env
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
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

// Use authenticated user from session.
$current_user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
if ($current_user_id === 0) {
     echo json_encode(['error' => 'Not logged in']);
     exit;
}  

$data = [
    'reserved' => [],
    'available' => []
];

/**
 * FETCH RESERVED CLASSES
 * Added: r.Status = 'active'
 * This ensures canceled (deactivated) classes disappear from this list.
 */
$sql_reserved = "
    SELECT r.ClassID, r.UserID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
    WHERE r.UserID = ? 
    AND r.Status = 'active'
    AND c.Status = 'active'
    AND f.Status = 'active'
    AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
    ORDER BY c.Class_Date, c.Class_Start_Time
";

$stmt1 = $conn->prepare($sql_reserved);
$stmt1->bind_param("i", $current_user_id);
$stmt1->execute();
$res_reserved = $stmt1->get_result();
while ($row = $res_reserved->fetch_assoc()) {
    $data['reserved'][] = $row;
}

/**
 * FETCH AVAILABLE CLASSES
 * Added: AND r.Status = 'active' inside the NOT EXISTS clause
 * This ensures that if a user has a 'deactivated' reservation, the class 
 * shows up in the available list again.
 */
$sql_available = "
    SELECT c.ClassID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
    FROM Classes c
    INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
    WHERE c.Status = 'active'
    AND f.Status = 'active'
    AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
    AND NOT EXISTS (
    SELECT 1 
    FROM Reservations r
    WHERE r.ClassID = c.ClassID AND r.UserID = ? AND r.Status = 'active')
    ORDER BY c.Class_Date, c.Class_Start_Time
";

$stmt2 = $conn->prepare($sql_available);
$stmt2->bind_param("i", $current_user_id);
$stmt2->execute();
$res_available = $stmt2->get_result();
while ($row = $res_available->fetch_assoc()) {
    $data['available'][] = $row;
}

echo json_encode($data);

$conn->close();
?>
