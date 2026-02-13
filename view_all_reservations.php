<?php
session_start();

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

// Handle DELETE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['class_id']) && isset($_POST['user_id'])) {
    // In your schema, the PK is a composite of ClassID and UserID
    $stmt = $conn->prepare("DELETE FROM Reservations WHERE ClassID = ? AND UserID = ?");
    $stmt->bind_param("ii", $_POST['class_id'], $_POST['user_id']);
    $stmt->execute();
    $stmt->close();
    exit;
}

// Handle FETCH
if (isset($_GET['action']) && $_GET['action'] === 'fetch') {
    
    // FIX: Combine Date and Time into a single DATETIME for a precise comparison against NOW()
    // This ensures that classes happening today are correctly filtered by their start time.
    $query = "SELECT r.ClassID, r.UserID, c.Title, f.Facility_Name, u.Email, c.Class_Date, c.Class_Start_Time, c.Class_End_Time 
              FROM Reservations r
              JOIN Classes c ON r.ClassID = c.ClassID
              JOIN Users u ON r.UserID = u.UserID
              JOIN Facilities f on c.FacilityID = f.FacilityID
              WHERE TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
              ORDER BY c.Class_Date ASC, c.Class_Start_Time ASC";

    $result = $conn->query($query);
    
    $reservations = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $reservations[] = $row;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($reservations);
    exit;
}

# Close connection
$conn->close();
?>
