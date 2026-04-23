<?php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

include 'auth.php';
require_user_ids(); // require admin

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

// Handle FETCH
if (isset($_GET['action']) && $_GET['action'] === 'fetch') {
    
    // UPDATED QUERY: Removed 'r.Status = active' to show everything.
    // We still keep f.Status, c.Status, and u.Status active filters if you want 
    // to only see reservations for valid facilities/classes/users.
    $query = "SELECT r.ClassID, r.UserID, r.Status, c.Title, f.Facility_Name, f.FacilityID, 
                     u.Email, c.Class_Date, c.Class_Start_Time, c.Class_End_Time
              FROM Reservations r
              INNER JOIN Classes c ON r.ClassID = c.ClassID
              INNER JOIN Users u ON r.UserID = u.UserID
              INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
              WHERE c.Status = 'active'
              AND u.Status = 'active'
              AND f.Status = 'active'
              AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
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
            <button class="back-btn" onclick="window.location.href='profile_dual.php'">← Back </button>
        </nav>
    </header>
    <!-- <?php include 'nav_header.php'; ?> -->
    <style>body { padding-top: 0 !important; }</style>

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
                        <th>Status</th> 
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
