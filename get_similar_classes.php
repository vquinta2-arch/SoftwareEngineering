<?php
require_once 'session_config.php';

header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    echo json_encode(['error' => 'Not logged in.']);
    exit;
}

$classId = $_GET['classId'] ?? null;
if (!$classId) {
    echo json_encode(['error' => 'Missing classId.']);
    exit;
}

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    echo json_encode(['error' => 'Failed to load .env file']);
    exit;
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    echo json_encode(['error' => 'DB Connection failed: ' . $conn->connect_error]);
    exit;
}

$stmt = $conn->prepare("CALL SearchForClass(?)");
if (!$stmt) {
    echo json_encode(['error' => 'Prepare failed: ' . $conn->error]);
    exit;
}

$stmt->bind_param("i", $classId);

if (!$stmt->execute()) {
    echo json_encode(['error' => 'Execute failed: ' . $stmt->error]);
    exit;
}

$result = $stmt->get_result();
$similarClasses = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $similarClasses[] = $row;
    }
}

// Always return an array, even if empty
echo json_encode($similarClasses);

$conn->close();
?>
