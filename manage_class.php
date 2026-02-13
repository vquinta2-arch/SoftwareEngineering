<?php
session_start();
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Use session user if available, otherwise hardcoded 1000 for testing
$userId = $_SESSION['user_id'] ?? 1000;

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
    die("❌ Missing required fields.");
}

// Load DB credentials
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

// Convert datetime-local to date + time
$dateTime = DateTime::createFromFormat('Y-m-d\TH:i', $classDateTime);
if (!$dateTime) {
    die("❌ Invalid date/time format.");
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
    die("❌ Facility not found.");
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
    die("❌ Class not found at this facility, date, or time.");
}

$classRow = $classResult->fetch_assoc();
$classId = (int)$classRow['ClassID'];
$classEndTime = $classRow['Class_End_Time'];
$classCapacity = (int)$classRow['Capacity'];

$classStartDateTime = new DateTime("{$classDate} {$classStartTime}");

function redirectWithStatus(string $status): void {
    header("Location: inventory_page.html?status={$status}");
    exit();
}

// ADD OR DROP logic
    if ($action === "add") {
        // Validation: past date, capacity, and time conflicts
    if ($classStartDateTime < new DateTime()) {
        redirectWithStatus('past');
    }

    $capacityStmt = $conn->prepare("SELECT COUNT(*) AS ReservedCount FROM Reservations WHERE ClassID = ?");
    $capacityStmt->bind_param("i", $classId);
    $capacityStmt->execute();
    $capacityResult = $capacityStmt->get_result();
    $capacityRow = $capacityResult->fetch_assoc();
    $capacityStmt->close();

    if ((int)$capacityRow['ReservedCount'] >= $classCapacity) {
        redirectWithStatus('full');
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
        redirectWithStatus('conflict');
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
        redirectWithStatus('duplicate');
    }

    $insertStmt = $conn->prepare(
        "INSERT INTO Reservations (UserID, ClassID) VALUES (?, ?)"
    );
    $insertStmt->bind_param("ii", $userId, $classId);

    if ($insertStmt->execute()) {
        redirectWithStatus('added');
    } else {
        redirectWithStatus('error');
    }

} else {
    die("❌ Invalid action.");
}
?>
