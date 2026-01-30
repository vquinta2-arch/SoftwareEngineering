<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);


$userId = 1000;

// Get POST values
$action    = $_POST['action'] ?? '';
$className = trim($_POST['className'] ?? '');
$classDate = $_POST['classDate'] ?? '';
$facility  = $_POST['facility'] ?? '';

if (!$action || !$className || !$classDate || !$facility) {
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


$classStmt = $conn->prepare(
    "SELECT ClassID 
     FROM Classes 
     WHERE ClassName = ? AND ClassDate = ? AND Facility = ?"
);

$classStmt->bind_param("sss", $className, $classDate, $facility);
$classStmt->execute();
$classResult = $classStmt->get_result();

if ($classResult->num_rows !== 1) {
    die("❌ Class not found.");
}

$classId = $classResult->fetch_assoc()['ClassID'];


if ($action === "add") {

    // Prevent duplicates
    $checkStmt = $conn->prepare(
        "SELECT 1 FROM Reservations WHERE UserID = ? AND ClassID = ?"
    );
    $checkStmt->bind_param("ii", $userId, $classId);
    $checkStmt->execute();
    $checkStmt->store_result();

    if ($checkStmt->num_rows > 0) {
        die("⚠️ Class already added for this user.");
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
