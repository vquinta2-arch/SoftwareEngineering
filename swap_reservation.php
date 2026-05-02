<?php
require_once 'session_config.php';

header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    echo json_encode(['success' => false, 'message' => '❌ Not logged in.']);
    exit;
}

$oldClassId = $_POST['oldClassId'] ?? null;
$newClassId = $_POST['newClassId'] ?? null;

if (!$oldClassId || !$newClassId) {
    echo json_encode(['success' => false, 'message' => '❌ Missing class IDs.']);
    exit;
}

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    echo json_encode(['success' => false, 'message' => '❌ Failed to load .env file']);
    exit;
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => '❌ DB Connection failed: ' . $conn->connect_error]);
    exit;
}

try {
    // 1. Attempt to register for the new class
    $stmt = $conn->prepare("CALL RegisterForClass(?, ?)");
    $stmt->bind_param("ii", $userId, $newClassId);
    
    if ($stmt->execute()) {
        $stmt->close();
        
        // 2. If successful, soft-cancel the old class reservation for auditability.
        $cancelStmt = $conn->prepare(
            "UPDATE Reservations
             SET Status = 'deactivated',
                 Cancel_Reason = 'Reservation swapped by user',
                 Cancelled_By_UserID = ?,
                 Cancelled_At = NOW()
             WHERE UserID = ? AND ClassID = ? AND Status = 'active'"
        );
        $cancelStmt->bind_param("iii", $userId, $userId, $oldClassId);
        $cancelStmt->execute();
        $cancelStmt->close();
        
        echo json_encode(['success' => true, 'message' => '✅ Reservation swapped successfully!']);
    } else {
        echo json_encode(['success' => false, 'message' => '❌ Failed to register for new class.']);
    }
} catch (mysqli_sql_exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>
