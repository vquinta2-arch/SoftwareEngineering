<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors', 1);
error_reporting(E_ALL);

function sendAlert($type, $message) {
    $_SESSION['alert'] = [
        "type"    => $type,
        "message" => $message
    ];
    header("Location: inventory_page.php");
    exit();
}

function sendJson($success, $message) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message]);
    exit();
}

try {
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        // Return JSON if this looks like an AJAX call, otherwise redirect
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || ($_POST['action'] ?? '') === 'add_by_id') {
            sendJson(false, 'Not logged in.');
        }
        sendAlert("error", "❌ Not logged in.");
    }

    $action  = $_POST['action'] ?? '';
    $classId = $_POST['classId'] ?? $_POST['class_id'] ?? null;

    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        if ($action === 'add_by_id') sendJson(false, 'Failed to load environment.');
        die("❌ Failed to load .env file");
    }

    $conn = new mysqli(
        $env['DB_HOST'],
        $env['DB_USER'],
        $env['DB_PASS'],
        $env['DB_NAME']
    );

    if ($conn->connect_error) {
        if ($action === 'add_by_id') sendJson(false, 'Database connection failed.');
        die("❌ DB Connection failed: " . $conn->connect_error);
    }

    // ── DROP ──────────────────────────────────────────────────────────
    if ($action === 'drop' && $classId) {
        $deleteStmt = $conn->prepare(
            "DELETE FROM Reservations WHERE UserID = ? AND ClassID = ?"
        );
        $deleteStmt->bind_param("ii", $userId, $classId);

        if ($deleteStmt->execute()) {
            $conn->close();
            $referrer = $_SERVER['HTTP_REFERER'] ?? 'profile_dual.php';
            if (strpos($referrer, 'inventory_page.php') !== false) {
                sendAlert("success", "Successfully dropped class.");
            }
            header("Location: {$referrer}?status=dropped");
            exit();
        } else {
            $conn->close();
            $referrer = $_SERVER['HTTP_REFERER'] ?? 'profile_dual.php';
            header("Location: {$referrer}?status=error");
            exit();
        }

    // ── ADD BY ID (from calendar_view.php) ───────────────────────────
    // Called with action=add_by_id and class_id — returns JSON
    } elseif ($action === 'add_by_id') {
        $classId = (int)($classId ?? 0);

        if (!$classId) {
            sendJson(false, 'Missing class ID.');
        }

        // Verify class exists and is in the future
        $checkStmt = $conn->prepare(
            "SELECT ClassID FROM Classes
             WHERE ClassID = ? AND TIMESTAMP(Class_Date, Class_Start_Time) > NOW()"
        );
        $checkStmt->bind_param('i', $classId);
        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows === 0) {
            $checkStmt->close();
            $conn->close();
            sendJson(false, 'Class not found or has already passed.');
        }
        $checkStmt->close();

        // Call the same stored procedure used by the form-based flow
        $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
        $insertStmt->bind_param("ii", $userId, $classId);
        $insertStmt->execute();
        $insertStmt->close();
        $conn->close();

        sendJson(true, 'Successfully registered!');

    // ── ADD (form-based from inventory_page.php) ──────────────────────
    } elseif ($action === 'add') {
        $className     = trim($_POST['className'] ?? '');
        $classDateTime = $_POST['classDate'] ?? '';
        $facility      = trim($_POST['facility'] ?? '');

        if (!$className || !$classDateTime || !$facility) {
            sendAlert("error", "❌ Missing required fields.");
        }

        $dateTime = DateTime::createFromFormat('Y-m-d\TH:i', $classDateTime);
        if (!$dateTime) {
            sendAlert("error", "❌ Invalid date/time format.");
        }

        $classDate      = $dateTime->format('Y-m-d');
        $classStartTime = $dateTime->format('H:i:s');

        // Lookup FacilityID
        $facStmt = $conn->prepare("SELECT FacilityID FROM Facilities WHERE Facility_Name = ?");
        $facStmt->bind_param("s", $facility);
        $facStmt->execute();
        $facResult  = $facStmt->get_result();
        $facilityId = null;
        if ($facRow = $facResult->fetch_assoc()) {
            $facilityId = (int)$facRow['FacilityID'];
        }
        $facStmt->close();

        if (!$facilityId) {
            sendAlert("error", "❌ Invalid facility selected.");
        }

        // Lookup class
        $classStmt = $conn->prepare(
            "SELECT ClassID, Class_End_Time, Capacity
             FROM Classes
             WHERE Title = ? AND FacilityID = ? AND Class_Date = ? AND Class_Start_Time = ?"
        );
        $classStmt->bind_param("siss", $className, $facilityId, $classDate, $classStartTime);
        $classStmt->execute();
        $classResult = $classStmt->get_result();

        if ($classRow = $classResult->fetch_assoc()) {
            $classId = (int)$classRow['ClassID'];

            $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
            $insertStmt->bind_param("ii", $userId, $classId);
            $insertStmt->execute();
            $insertStmt->close();

            sendAlert("success", "Successfully registered!");
        } else {
            sendAlert("error", "❌ Class not found at this facility, date, or time.");
        }

    } else {
        if ($action === 'add_by_id') sendJson(false, 'Invalid action.');
        sendAlert("error", "❌ Invalid action.");
    }

} catch (mysqli_sql_exception $e) {
    if (($action ?? '') === 'add_by_id') {
        sendJson(false, $e->getMessage());
    }
    sendAlert("error", $e->getMessage());
}
?>
