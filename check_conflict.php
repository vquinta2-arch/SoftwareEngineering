<?php
header('Content-Type: application/json');

require_once 'session_config.php';

// Load .env
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    echo json_encode(['has_conflict' => false, 'error' => 'Failed to load environment']);
    exit;
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    echo json_encode(['has_conflict' => false, 'error' => 'Database connection failed']);
    exit;
}

// Accept class_id from either JSON body (calendar_view.php) or GET params
$input    = json_decode(file_get_contents('php://input'), true);
$class_id = 0;

if (!empty($input['class_id'])) {
    $class_id = (int) $input['class_id'];
} elseif (!empty($_GET['class_id'])) {
    $class_id = (int) $_GET['class_id'];
}

// Also support legacy GET-param mode (used by any existing code)
$user_id    = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$class_date = isset($_GET['class_date']) ? $_GET['class_date'] : '';
$start_time = isset($_GET['start_time']) ? $_GET['start_time'] : '';
$end_time   = isset($_GET['end_time'])   ? $_GET['end_time']   : '';

// ── If called with raw time params (legacy mode), run original logic ──
if ($class_date && $start_time && $end_time && !$class_id) {
    $legacy_user = isset($_GET['user_id']) ? (int) $_GET['user_id'] : $user_id;

    $query = "
        SELECT c.Title, c.Class_Start_Time, c.Class_End_Time
        FROM Reservations r
        INNER JOIN Classes c ON r.ClassID = c.ClassID
        WHERE r.UserID = ?
          AND c.Class_Date = ?
          AND (
              (c.Class_Start_Time < ? AND c.Class_End_Time > ?)
              OR (c.Class_Start_Time >= ? AND c.Class_Start_Time < ?)
              OR (c.Class_End_Time > ?  AND c.Class_End_Time <= ?)
          )
    ";
    $stmt = $conn->prepare($query);
    $stmt->bind_param(
        'isssssss',
        $legacy_user, $class_date,
        $end_time, $start_time,
        $start_time, $end_time,
        $start_time, $end_time
    );
    $stmt->execute();
    $result = $stmt->get_result();

    $conflicts = [];
    while ($row = $result->fetch_assoc()) {
        $conflicts[] = $row;
    }
    $stmt->close();
    $conn->close();

    echo json_encode([
        'has_conflict' => count($conflicts) > 0,
        'conflicts'    => $conflicts
    ]);
    exit;
}

// ── New mode: called with class_id from calendar_view.php ──
if ($class_id <= 0) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Missing class_id']);
    exit;
}

if (!$user_id) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

// Fetch the target class
$stmtClass = $conn->prepare("
    SELECT ClassID, Class_Date, Class_Start_Time, Class_End_Time, Capacity
    FROM Classes WHERE ClassID = ?
");
$stmtClass->bind_param('i', $class_id);
$stmtClass->execute();
$target = $stmtClass->get_result()->fetch_assoc();
$stmtClass->close();

if (!$target) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Class not found']);
    exit;
}

// Check 1: class is in the future
if (strtotime($target['Class_Date'] . ' ' . $target['Class_Start_Time']) <= time()) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'This class has already started or passed.']);
    exit;
}

// Check 2: user not already booked
$stmtAlready = $conn->prepare("SELECT 1 FROM Reservations WHERE ClassID = ? AND UserID = ?");
$stmtAlready->bind_param('ii', $class_id, $user_id);
$stmtAlready->execute();
$stmtAlready->store_result();
if ($stmtAlready->num_rows > 0) {
    $stmtAlready->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'You are already registered for this class.']);
    exit;
}
$stmtAlready->close();

// Check 3: class not at capacity
$stmtCount = $conn->prepare("SELECT COUNT(*) AS enrolled FROM Reservations WHERE ClassID = ?");
$stmtCount->bind_param('i', $class_id);
$stmtCount->execute();
$enrolled = (int) $stmtCount->get_result()->fetch_assoc()['enrolled'];
$stmtCount->close();

if ($enrolled >= (int) $target['Capacity']) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Sorry, this class is now full.']);
    exit;
}

// Check 4: no time overlap with existing reservations
$stmtConflict = $conn->prepare("
    SELECT c.ClassID, c.Title, c.Class_Start_Time, c.Class_End_Time
    FROM Reservations r
    JOIN Classes c ON r.ClassID = c.ClassID
    WHERE r.UserID    = ?
      AND c.Class_Date = ?
      AND c.ClassID   != ?
      AND c.Class_Start_Time < ?
      AND c.Class_End_Time   > ?
");
$stmtConflict->bind_param(
    'isiss',
    $user_id,
    $target['Class_Date'],
    $class_id,
    $target['Class_End_Time'],
    $target['Class_Start_Time']
);
$stmtConflict->execute();
$conflictRow = $stmtConflict->get_result()->fetch_assoc();
$stmtConflict->close();

if ($conflictRow) {
    $conn->close();
    $s = date('g:i A', strtotime($conflictRow['Class_Start_Time']));
    $e = date('g:i A', strtotime($conflictRow['Class_End_Time']));
    echo json_encode([
        'success' => false,
        'message' => "Time conflict with \"{$conflictRow['Title']}\" ({$s} – {$e}) on the same day."
    ]);
    exit;
}

$conn->close();
echo json_encode(['success' => true, 'message' => 'No conflicts. Ready to book.']);

