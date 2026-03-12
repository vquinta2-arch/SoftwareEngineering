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
    $action = $_POST['action'] ?? '';
    $classId = $_POST['classId'] ?? null;

    $env = parse_ini_file(dirname(__DIR__) . '/.env');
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

    // CHANGE: Handle DROP action separately and early
    // Drop action only needs classId (sent from profile_dual.php drop button)
    // No need to look up class details - just delete from Reservations table
    if ($action === 'drop' && $classId) {
        // Delete reservation record for this user and class
        $deleteStmt = $conn->prepare(
            "DELETE FROM Reservations WHERE UserID = ? AND ClassID = ?"
        );
        $deleteStmt->bind_param("ii", $userId, $classId);
        
        if ($deleteStmt->execute()) {
            $conn->close();
            // Redirect back to referring page (profile_dual.php) with success status
            $referrer = $_SERVER['HTTP_REFERER'] ?? 'profile_dual.php';
            if (strpos($referrer, 'inventory_page.php') !== false) {
                sendAlert("success", "Successfully dropped class.");
            }
            header("Location: {$referrer}?status=dropped");
            exit();
        } else {
            $conn->close();
            // Redirect back with error status
            $referrer = $_SERVER['HTTP_REFERER'] ?? 'profile_dual.php';
            header("Location: {$referrer}?status=error");
            exit();
        }
    }else if($action ==="add"){
        $className   = trim($_POST['className'] ?? '');
        $classDateTime = $_POST['classDate'] ?? '';
        $facility    = trim($_POST['facility'] ?? '');
    
        // For ADD action, need className, classDate, facility (validate below)
        if (!$className || !$classDateTime || !$facility) {
            sendAlert("error", "❌ Missing required fields.");
        }
    
        // Convert datetime-local to date + time
        $dateTime = DateTime::createFromFormat('Y-m-d\TH:i', $classDateTime);
        if (!$dateTime) {
            sendAlert("error", "❌ Invalid date/time format.");
        }
        
        $classDate = $dateTime->format('Y-m-d');
        $classStartTime = $dateTime->format('H:i:s');
    
        // 1. Lookup FacilityID by Name
        $facStmt = $conn->prepare("SELECT FacilityID FROM Facilities WHERE Facility_Name = ?");
        $facStmt->bind_param("s", $facility);
        $facStmt->execute();
        $facResult = $facStmt->get_result();
        $facilityId = null;
        if ($facRow = $facResult->fetch_assoc()) {
            $facilityId = (int)$facRow['FacilityID'];
        }
        $facStmt->close();

        if (!$facilityId) {
            sendAlert("error", "❌ Invalid facility selected.");
        }

        // 2. Lookup class by title + facility + date + start time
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
            
            // Call procedure - it handles all validations (past date, capacity, conflict, duplicates)
            $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
            $insertStmt->bind_param("ii", $userId, $classId);
            $insertStmt->execute();
            $insertStmt->close();
    
            sendAlert("success", "Successfully registered!");
        } else {
            sendAlert("error", "❌ Class not found at this facility, date, or time.");
        }
    
    }else{
        sendAlert("error", "❌ Invalid action.");
    }
}catch (mysqli_sql_exception $e){
    sendAlert("error", $e->getMessage());
}

?>
