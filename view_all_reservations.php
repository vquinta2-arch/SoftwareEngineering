<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

include 'auth.php';
require_staff_access(); // Only staff can access this page

// Load database credentials from .env
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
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
    
    // Combine Date and Time into a single DATETIME for a precise comparison against NOW()
    $query = "SELECT r.ClassID, r.UserID, c.Title, f.Facility_Name, u.Email, c.Class_Date, c.Class_Start_Time, c.Class_End_Time
          FROM Reservations r
          INNER JOIN Classes c ON r.ClassID = c.ClassID
          INNER JOIN Users u ON r.UserID = u.UserID
          INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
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

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View All Reservations - FitAustin</title>
    <link rel="stylesheet" href="view_all_reservations.css">
</head>
<body>
    <div class="gradient-bg"></div>

    <header>
        <a href="home_page.html" class="logo">FitAustin</a>
        <nav>
            <button class="back-btn" onclick="window.location.href="profile_dual.php"> Back </button>
        </nav>
    </header>

    <div class="container">
        <h1>Current & Future Reservations</h1>
        
        <input type="text" id="reservationSearch" class="search-box" placeholder="Filter by email or class name...">

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Reservation ID</th>
                        <th>Class Title</th>
                        <th>Facility</th>
                        <th>User Email</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="reservationTableBody">
                    </tbody>
            </table>
        </div>
    </div>

    <script src="view_all_reservations.js"></script>
</body>
</html>

