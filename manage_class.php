<?php
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

$action = $input['action'] ?? $_POST['action'] ?? '';
$className = trim($input['className'] ?? $_POST['className'] ?? '');
// $classType = trim($input['classType'] ?? $_POST['classType'] ?? '');
$classDateTime = trim($input['classDate'] ?? $_POST['classDate'] ?? '');
$facility = trim($input['facility'] ?? $_POST['facility'] ?? '');

if ($action === '' || $className === '' || $classDateTime === '' || $facility === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Missing required fields.'
    ]);
    exit;
}

$host = 'localhost';
$dbusername = 'root';
$dbpassword = '';
$dbname = 'FusionFitness';

$conn = new mysqli($host, $dbusername, $dbpassword, $dbname);

if ($conn->connect_error) {
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed.'
    ]);
    exit;
}

// Convert datetime-local to date/time
$dateTime = DateTime::createFromFormat('Y-m-d\TH:i', $classDateTime);
if (!$dateTime) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid date/time format.'
    ]);
    $conn->close();
    exit;
}

$classDate = $dateTime->format('Y-m-d');
$classStartTime = $dateTime->format('H:i:s');

// Lookup facility by name
$facilityStmt = $conn->prepare('SELECT FacilityID FROM Facilities WHERE Facility_Name = ?');
$facilityStmt->bind_param('s', $facility);
$facilityStmt->execute();
$facilityResult = $facilityStmt->get_result();
$facilityRow = $facilityResult->fetch_assoc();
$facilityStmt->close();

if (!$facilityRow) {
    echo json_encode([
        'success' => false,
        'message' => 'Facility not found. Please check the facility name.'
    ]);
    $conn->close();
    exit;
}

$facilityId = (int)$facilityRow['FacilityID'];

// Lookup class by title + facility + date + start time
$classStmt = $conn->prepare('SELECT ClassID FROM Classes WHERE Title = ? AND FacilityID = ? AND Class_Date = ? AND Class_Start_Time = ?');
$classStmt->bind_param('siss', $className, $facilityId, $classDate, $classStartTime);
$classStmt->execute();
$classResult = $classStmt->get_result();
$classRow = $classResult->fetch_assoc();
$classStmt->close();

if (!$classRow) {
    echo json_encode([
        'success' => false,
        'message' => 'Class not found at this facility. Please verify the class name and time.'
    ]);
    $conn->close();
    exit;
}

$classId = (int)$classRow['ClassID'];

if ($action === 'add') {
    // Get a default user (for now, using the first user in the database)
    $userStmt = $conn->prepare('SELECT UserID FROM Users LIMIT 1');
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    $userRow = $userResult->fetch_assoc();
    $userStmt->close();

    if (!$userRow) {
        echo json_encode([
            'success' => false,
            'message' => 'No user found in the system.'
        ]);
        $conn->close();
        exit;
    }

    // $userId = (int)$userRow['UserID'];
    $userId = (int) 1000;

    $insertStmt = $conn->prepare('INSERT INTO Reservations (ClassID, UserID) VALUES (?, ?)');
    $insertStmt->bind_param('ii', $classId, $userId);

    if ($insertStmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Class added to your schedule.'
        ]);
    } else {
        $error = $conn->errno === 1062 ? 'You are already enrolled in this class.' : 'Unable to add class.';
        echo json_encode([
            'success' => false,
            'message' => $error
        ]);
    }

    $insertStmt->close();
} elseif ($action === 'drop') {
    // Get a default user
    $userStmt = $conn->prepare('SELECT UserID FROM Users LIMIT 1');
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    $userRow = $userResult->fetch_assoc();
    $userStmt->close();

    if (!$userRow) {
        echo json_encode([
            'success' => false,
            'message' => 'No user found in the system.'
        ]);
        $conn->close();
        exit;
    }

    // $userId = (int)$userRow['UserID'];
    $userId = (int) 1000;

    $deleteStmt = $conn->prepare('DELETE FROM Reservations WHERE ClassID = ? AND UserID = ?');
    $deleteStmt->bind_param('ii', $classId, $userId);

    if ($deleteStmt->execute() && $deleteStmt->affected_rows > 0) {
        echo json_encode([
            'success' => true,
            'message' => 'Class dropped successfully.'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'No matching reservation found to drop.'
        ]);
    }

    $deleteStmt->close();
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid action.'
    ]);
}
header("Location: inventory_page.html");
exit();

$conn->close();
?>
