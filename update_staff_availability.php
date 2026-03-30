<?php
session_start();

// Require authenticated user
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include auth helper
include 'auth.php';

// Verify user is instructor
require_instructor();

$userId = (int) $_SESSION['user_id'];

// Load database credentials
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die("Failed to load .env file");
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

// Handle POST request to update hours
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $startTime = isset($_POST['start_time']) ? trim($_POST['start_time']) : '';
    $endTime = isset($_POST['end_time']) ? trim($_POST['end_time']) : '';

    // Validate time format (HH:MM)
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $endTime)) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    // Validate that start time is before end time
    if ($startTime >= $endTime) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    // Get instructor ID
    $instructorStmt = $conn->prepare("SELECT InstructID FROM Instructors WHERE UserID = ?");
    $instructorStmt->bind_param("i", $userId);
    $instructorStmt->execute();
    $instructorResult = $instructorStmt->get_result();
    $instructorRow = $instructorResult->fetch_assoc();
    $instructorStmt->close();

    if (!$instructorRow) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    $instructorId = $instructorRow['InstructID'];

    // Check for conflicts: ensure no upcoming classes fall outside new hours on any day
    // Note: For this sprint, we only prevent changes that would invalidate existing reservations
    // A class is invalidated if it exists but would fall outside the new hours
    $conflictStmt = $conn->prepare("
        SELECT COUNT(*) as conflict_count
        FROM Classes c
        WHERE c.InstructID = ?
          AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
          AND (
            TIME(c.Class_Start_Time) < ? OR 
            TIME(c.Class_End_Time) > ?
          )
    ");
    $conflictStmt->bind_param("iss", $instructorId, $startTime, $endTime);
    $conflictStmt->execute();
    $conflictResult = $conflictStmt->get_result();
    $conflictRow = $conflictResult->fetch_assoc();
    $conflictStmt->close();

    if ($conflictRow['conflict_count'] > 0) {
        // Cannot update hours because it would invalidate existing classes
        header('Location: staff_dashboard.php?status=hours_conflict');
        exit;
    }

    // Update the hours
    $updateStmt = $conn->prepare("
        UPDATE Instructors
        SET Hours_Start_Time = ?, Hours_End_Time = ?
        WHERE UserID = ?
    ");
    $updateStmt->bind_param("ssi", $startTime, $endTime, $userId);

    if ($updateStmt->execute()) {
        $updateStmt->close();
        $conn->close();
        header('Location: staff_dashboard.php?status=hours_updated');
        exit;
    } else {
        $updateStmt->close();
        $conn->close();
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }
}

$conn->close();
header('Location: staff_dashboard.php?status=hours_error');
exit;
