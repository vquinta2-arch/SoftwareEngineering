<?php
/**
 * UPDATE STAFF AVAILABILITY ENDPOINT
 * 
 * Purpose: Backend API for instructors to update their work hours
 * 
 * Constraints (Sprint Requirement):
 *   - Prevents changes that would invalidate existing classes/reservations
 *   - Validates time format and logical order
 *   - Only instructors can access this endpoint
 * 
 * Flow:
 *   1. Verify user is instructor and logged in
 *   2. Validate time inputs (format: HH:MM)
 *   3. Check for conflicts with upcoming classes
 *   4. Update Instructors table if no conflicts
 *   5. Redirect with status message to staff_dashboard.php
 */

require_once 'session_config.php';
include 'auth.php';

// Require authenticated user
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include auth helper functions
include 'auth.php';

// Verify user is instructor (die if not)
require_staff_access();

$userId = (int) $_SESSION['user_id'];

// Load database credentials
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die("Failed to load .env file");
}

// Establish database connection
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

// ─────────────────────────────────────────
// HANDLE POST REQUEST - Update Hours
// ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Extract and sanitize time inputs from form
    $startTime = isset($_POST['start_time']) ? trim($_POST['start_time']) : '';
    $endTime = isset($_POST['end_time']) ? trim($_POST['end_time']) : '';

    // Validate time format: HH:MM (e.g., 09:00, 17:30)
    // Regex ensures valid 24-hour format
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $endTime)) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    // Validate logical time order: start time must be before end time
    if ($startTime >= $endTime) {
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }

    // ─────────────────────────────────────────
    // GET INSTRUCTOR ID
    // ─────────────────────────────────────────
    // Fetch InstructID from database using current user ID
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

    // ─────────────────────────────────────────
    // CHECK FOR CONFLICTS WITH EXISTING CLASSES
    // ─────────────────────────────────────────
    // SPRINT CONSTRAINT: Cannot change hours if it would invalidate existing classes
    // This ensures no existing reservations are broken by the update
    // 
    // A conflict occurs if:
    //   - Class is in the future (TIMESTAMP >= NOW())
    //   - Class starts before or ends after the proposed new hours
    //
    // Example: If trying to set hours 10:00-17:00, but have a class at 08:00-09:00,
    //          this is a conflict because the class would fall outside new hours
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

    // If conflicts found, reject the update and inform user
    if ($conflictRow['conflict_count'] > 0) {
        // Cannot update hours because it would invalidate existing classes
        header('Location: staff_dashboard.php?status=hours_conflict');
        exit;
    }

    // ─────────────────────────────────────────
    // UPDATE INSTRUCTOR HOURS IN DATABASE
    // ─────────────────────────────────────────
    // All validations passed, update the hours in Instructors table
    $updateStmt = $conn->prepare("
        UPDATE Instructors
        SET Hours_Start_Time = ?, Hours_End_Time = ?
        WHERE UserID = ?
    ");
    $updateStmt->bind_param("ssi", $startTime, $endTime, $userId);

    // Execute update and redirect with appropriate status
    if ($updateStmt->execute()) {
        $updateStmt->close();
        $conn->close();
        // Success: redirect with success status for banner display
        header('Location: staff_dashboard.php?status=hours_updated');
        exit;
    } else {
        $updateStmt->close();
        $conn->close();
        // Database error: redirect with error status
        header('Location: staff_dashboard.php?status=hours_error');
        exit;
    }
}

// If request is not POST, close connection and redirect
$conn->close();
header('Location: staff_dashboard.php?status=hours_error');
exit;
