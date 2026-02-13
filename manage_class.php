<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$userId = 1000;

// Get POST values
$action    = $_POST['action'] ?? '';
$className = trim($_POST['className'] ?? '');
$classDateTime = $_POST['classDate'] ?? '';
$facility = trim($_POST['facility'] ?? '');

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
    "SELECT ClassID 
     FROM Classes 
     WHERE Title = ? AND FacilityID = ? AND Class_Date = ? AND Class_Start_Time = ?"
);
$classStmt->bind_param("siss", $className, $facilityId, $classDate, $classStartTime);
$classStmt->execute();
$classResult = $classStmt->get_result();

if ($classResult->num_rows !== 1) {
    die("❌ Class not found at this facility, date, or time.");
}

$classId = $classResult->fetch_assoc()['ClassID'];

// ADD OR DROP logic
if ($action === "add") {
    // Prevent duplicates
    $checkStmt = $conn->prepare(
        "SELECT 1 FROM Reservations WHERE UserID = ? AND ClassID = ?"
    );
    $checkStmt->bind_param("ii", $userId, $classId);
    $checkStmt->execute();
    $checkStmt->store_result();

    if ($checkStmt->num_rows > 0) {
        // Already added, redirect with message (optional: you can pass message via GET)
        header("Location: inventory_page.html");
        exit();
    }

    $insertStmt = $conn->prepare(
        "INSERT INTO Reservations (UserID, ClassID) VALUES (?, ?)"
    );
    $insertStmt->bind_param("ii", $userId, $classId);

    if ($insertStmt->execute()) {
        header("Location: inventory_page.html");
        exit();
    } else {
        die("❌ Failed to add class.");
    }

} elseif ($action === "drop") {
    $deleteStmt = $conn->prepare(
        "DELETE FROM Reservations WHERE UserID = ? AND ClassID = ?"
    );
    $deleteStmt->bind_param("ii", $userId, $classId);

    if ($deleteStmt->execute()) {
        header("Location: inventory_page.html");
        exit();
    } else {
        die("❌ Failed to drop class.");
    }

} else {
    die("❌ Invalid action.");
}
?>
