<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors', 1);
error_reporting(E_ALL);

function sendAlert($type, $message) {
    $_SESSION['alert'] = [
        "type" => $type,
        "message" => $message
    ];
    header("Location: inventory_page.php");
    exit();
}

try{
$userId = $_SESSION['user_id'] ?? null; // Use logged-in user instead of a hardcoded ID
if (!$userId) {
    sendAlert("error", "❌ Not logged in.");
}

// Get POST values
$action      = $_POST['action'] ?? '';
$classId     = $_POST['classId'] ?? null;
$className   = trim($_POST['className'] ?? '');
$classDateTime = $_POST['classDate'] ?? '';
$facility    = trim($_POST['facility'] ?? '');

// CHANGE: Handle DROP action separately and early
// Drop action only needs classId (sent from profile_dual.php drop button)
// No need to look up class details - just delete from Reservations table
if ($action === 'drop' && $classId) {
    $classId = (int)$classId; // Sanitize classId as integer
    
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
        die("❌ DB Connection failed: " . $conn->connect_error);
    }
    
    // Delete reservation record for this user and class
    $deleteStmt = $conn->prepare(
        "DELETE FROM Reservations WHERE UserID = ? AND ClassID = ?"
    );
    $deleteStmt->bind_param("ii", $userId, $classId);
    
    if ($deleteStmt->execute()) {
        $conn->close();
        // Redirect back to referring page (profile_dual.php) with success status
        $referrer = $_SERVER['HTTP_REFERER'] ?? 'profile_dual.php';
        header("Location: {$referrer}?status=dropped");
        exit();
    } else {
        $conn->close();
        // Redirect back with error status
        $referrer = $_SERVER['HTTP_REFERER'] ?? 'profile_dual.php';
        header("Location: {$referrer}?status=error");
        exit();
    }
}

// For ADD action, need className, classDate, facility (validate below)
if (!$action || !$className || !$classDateTime || !$facility) {
    sendAlert("error", "❌ Missing required fields.");
}

// Load DB credentials
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    sendAlert("error", "❌ Failed to load database credentials.");
}

$conn = new mysqli(
    $env['DB_HOST'],
    $env['DB_USER'],
    $env['DB_PASS'],
    $env['DB_NAME']
);

if ($conn->connect_error) {
    sendAlert("error", "❌ Database connection failed.");
}

// Convert datetime-local to date + time
$dateTime = DateTime::createFromFormat('Y-m-d\TH:i', $classDateTime);
if (!$dateTime) {
    sendAlert("error", "❌ Invalid date/time format.");
}

$classDate = $dateTime->format('Y-m-d');
$classStartTime = $dateTime->format('H:i:s');

// Lookup FacilityID
$facilityStmt = $conn->prepare("SELECT FacilityID FROM Facilities WHERE Facility_Name = ?");
$facilityStmt->bind_param("s", $facility);
$facilityStmt->execute();
$facilityResult = $facilityStmt->get_result();
$facilityRow = $facilityResult->fetch_assoc();
$facilityStmt->close();

if (!$facilityRow) {
    sendAlert("error", "❌ Facility not found.");
}

$facilityId = (int)$facilityRow['FacilityID'];

// Lookup class by title + facility + date + start time
$classStmt = $conn->prepare(
    "SELECT ClassID, Class_End_Time, Capacity
     FROM Classes
     WHERE Title = ? AND FacilityID = ? AND Class_Date = ? AND Class_Start_Time = ?"
);
$classStmt->bind_param("siss", $className, $facilityId, $classDate, $classStartTime);
$classStmt->execute();
$classResult = $classStmt->get_result();

if ($classResult->num_rows !== 1) {
    sendAlert("error", "❌ Class not found at this facility, date, or time.");
}

$classRow = $classResult->fetch_assoc();
$classId = (int)$classRow['ClassID'];
$classEndTime = $classRow['Class_End_Time'];
$classCapacity = (int)$classRow['Capacity'];
$classStartDateTime = new DateTime("{$classDate} {$classStartTime}");

// ADD OR DROP logic
    if ($action === "add") {
        // Validation: past date, capacity, and time conflicts
    if ($classStartDateTime < new DateTime()) {
        sendAlert("error", "❌ Cannot register for past classes.");
    }

    $capacityStmt = $conn->prepare("SELECT COUNT(*) AS ReservedCount FROM Reservations WHERE ClassID = ?");
    $capacityStmt->bind_param("i", $classId);
    $capacityStmt->execute();
    $capacityResult = $capacityStmt->get_result();
    $capacityRow = $capacityResult->fetch_assoc();
    $capacityStmt->close();

    if ((int)$capacityRow['ReservedCount'] >= $classCapacity) {
        sendAlert("error", "❌ Class is at full capacity.");
    }

    $conflictStmt = $conn->prepare(
        "SELECT 1
         FROM Reservations r
         JOIN Classes c ON r.ClassID = c.ClassID
         WHERE r.UserID = ?
           AND c.Class_Date = ?
           AND c.Class_Start_Time < ?
           AND c.Class_End_Time > ?
           AND r.ClassID <> ?"
    );
    $conflictStmt->bind_param("isssi", $userId, $classDate, $classEndTime, $classStartTime, $classId);
    $conflictStmt->execute();
    $conflictStmt->store_result();
    if ($conflictStmt->num_rows > 0) {
        $conflictStmt->close();
        sendAlert("error", "❌ Class has a time conflict with another class.");
    }
    $conflictStmt->close();

    // Prevent duplicates
    $checkStmt = $conn->prepare(
        "SELECT 1 FROM Reservations WHERE UserID = ? AND ClassID = ?"
    );
    $checkStmt->bind_param("ii", $userId, $classId);
    $checkStmt->execute();
    $checkStmt->store_result();

    if ($checkStmt->num_rows > 0) {
        // Already added, redirect with message (optional: you can pass message via GET)
        sendAlert("error", "❌ Already registered for this class.");
    }
    $checkStmt->close();

    $insertStmt = $conn->prepare(
        "CALL RegisterForClass(?, ?)"
    );
    $insertStmt->bind_param("ii", $userId, $classId);
    $insertStmt->execute();
    $insertStmt->close();

    sendAlert("success", "Successfully registered!");

    } elseif ($action === "drop") {
        $deleteStmt = $conn->prepare(
            "DELETE FROM Reservations WHERE UserID = ? AND ClassID = ?"
        );
        $deleteStmt->bind_param("ii", $userId, $classId);
        $deleteStmt->execute();
        $deleteStmt->close();

        sendAlert("success", "Successfully dropped class.");
    }else{
        sendAlert("error", "❌ Invalid action.");
    }
}catch (mysqli_sql_exception $e){
    sendAlert("error", $e->getMessage());
}

?>
