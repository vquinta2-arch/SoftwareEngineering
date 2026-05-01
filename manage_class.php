<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors', 1);
error_reporting(E_ALL);

function sendAlert($type, $message) {
    $_SESSION['alert'] = ["type" => $type, "message" => $message];
    header("Location: inventory_page.php");
    exit();
}

function sendJson($success, $message) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message]);
    exit();
}

// ── Webhook Helpers ──────────────────────────────────────────────

function notifyStaffUserJoined(mysqli $conn, int $classId, string $studentName, string $webhookUrl): void {
    $sql = "SELECT c.Title, c.Class_Date, c.Class_Start_Time, fr.Room_Name, f.Facility_Name,
                   u.First_Name AS InstructorFirst, u.Last_Name AS InstructorLast, u.Email AS InstructorEmail
            FROM Classes c
            LEFT JOIN Facilities f ON c.FacilityID = f.FacilityID
            LEFT JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID
            LEFT JOIN Instructors i ON c.InstructID = i.InstructID
            LEFT JOIN Users u ON i.UserID = u.UserID
            WHERE c.ClassID = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $classId);
    $stmt->execute();
    $class = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$class) return; 

    $payload = [
        "event_type"      => "USER_JOINED_CLASS",
        "student_name"    => $studentName,
        "class_title"     => $class['Title'],
        "class_date"      => $class['Class_Date'],
        "class_time"      => date('g:i A', strtotime($class['Class_Start_Time'])),
        "facility_name"   => $class['Facility_Name'] ?? 'FitAustin',
        "room_name"       => $class['Room_Name'] ?? 'TBD',
        "instructor_name" => ($class['InstructorFirst'] ?? 'Staff') . ' ' . ($class['InstructorLast'] ?? ''),
        "instructor_email"=> $class['InstructorEmail'] ?? '',
        "timestamp"       => date('Y-m-d H:i:s')
    ];

    $ch = curl_init($webhookUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2); // Lowered timeout for background speed
    @curl_exec($ch);
    curl_close($ch);
}

function notifyStaffCancellation(mysqli $conn, int $classId, string $reason, string $studentName, string $webhookUrl): void {
    $sql = "SELECT c.Title, c.Class_Date, c.Class_Start_Time, fr.Room_Name, f.Facility_Name,
                   u.First_Name AS InstructorFirst, u.Last_Name AS InstructorLast, u.Email AS InstructorEmail
            FROM Classes c
            LEFT JOIN Facilities f ON c.FacilityID = f.FacilityID
            LEFT JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID
            LEFT JOIN Instructors i ON c.InstructID = i.InstructID
            LEFT JOIN Users u ON i.UserID = u.UserID
            WHERE c.ClassID = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $classId);
    $stmt->execute();
    $class = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$class) return; 

    $payload = [
        "event_type"      => "USER_CANCELLED_CLASS",
        "student_name"    => $studentName,
        "class_title"     => $class['Title'],
        "class_date"      => $class['Class_Date'],
        "class_time"      => date('g:i A', strtotime($class['Class_Start_Time'])),
        "facility_name"   => $class['Facility_Name'] ?? 'FitAustin',
        "room_name"       => $class['Room_Name'] ?? 'TBD',
        "instructor_name" => ($class['InstructorFirst'] ?? 'Staff') . ' ' . ($class['InstructorLast'] ?? ''),
        "instructor_email"=> $class['InstructorEmail'] ?? '',
        "cancel_reason"   => $reason ?: "No reason provided",
        "timestamp"       => date('Y-m-d H:i:s')
    ];

    $ch = curl_init($webhookUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2); // Lowered timeout
    @curl_exec($ch);
    curl_close($ch);
}

// ── Email helpers ────────────────────────────────────────────────
function buildEmailHeaders(): string {
    return "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: FitAustin <no-reply@fitaustin.com>";
}

function notifyInstructor(mysqli $conn, int $classID, string $studentName): void {
    $sql = "SELECT u.Email, u.First_Name AS InstructorFirst, c.Title, c.Class_Date, 
                   c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
            FROM Classes c
            JOIN Instructors i ON i.InstructID = c.InstructID
            JOIN Users u ON u.UserID = i.UserID
            JOIN Facilities f ON f.FacilityID = c.FacilityID
            WHERE c.ClassID = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $classID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || empty($row['Email'])) return;

    $subject = "📋 New booking: {$row['Title']}";
    $date = date('l, F j, Y', strtotime($row['Class_Date']));
    $start = date('g:i A', strtotime($row['Class_Start_Time']));
    $body = "<h2>New Enrollment!</h2><p>Student <b>$studentName</b> just booked <b>{$row['Title']}</b> for $date at $start.</p>";
    @mail($row['Email'], $subject, $body, buildEmailHeaders());
}

// ── Main logic ──────────────────────────────────────────────────
try {
    $userId = $_SESSION['user_id'] ?? null;
    $action = $_POST['action'] ?? '';
    $classId = $_POST['classId'] ?? $_POST['class_id'] ?? $_POST['id'] ?? null;

    if (!$userId) {
        if (in_array($action, ['add', 'add_by_id'])) sendJson(false, 'Not logged in.');
        sendAlert("error", "❌ Not logged in.");
    }

    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

    // ── DROP ───────────────────────────────────────────────────
    if ($action === 'drop' && $classId) {
        $reason = trim($_POST['cancel_reason'] ?? '');
        $updateStmt = $conn->prepare("UPDATE Reservations SET Status = 'deactivated', Cancel_Reason = ?, Cancelled_By_UserID = ?, Cancelled_At = NOW() WHERE UserID = ? AND ClassID = ? AND Status = 'active'");
        $updateStmt->bind_param("siii", $reason, $userId, $userId, $classId);

        if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {
            $nameStmt = $conn->prepare("SELECT First_Name, Last_Name FROM Users WHERE UserID = ?");
            $nameStmt->bind_param('i', $userId);
            $nameStmt->execute();
            $nr = $nameStmt->get_result()->fetch_assoc();
            $studentName = $nr ? trim($nr['First_Name'] . ' ' . $nr['Last_Name']) : 'A student';
            $nameStmt->close();

            if (!empty($env['N8N_WEBHOOK_STAFF_USER_CANCEL'])) {
                notifyStaffCancellation($conn, (int)$classId, $reason, $studentName, $env['N8N_WEBHOOK_STAFF_USER_CANCEL']);
            }
            sendAlert("success", "Cancelled successfully.");
        } else {
            sendAlert("error", "Could not cancel.");
        }

    // ── ADD (Optimized: Success First / Background Tasks) ──────
    } elseif ($action === 'add' || $action === 'add_by_id') {
        if (!$classId) {
            sendJson(false, "Error: Missing Class ID.");
        }

        $classId = (int)$classId;

        // Step 1: Immediate Registration in Database
        $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
        $insertStmt->bind_param("ii", $userId, $classId);
        $insertStmt->execute();
        $insertStmt->close();

        // Step 2: Disconnect the Browser immediately
        // This makes the frontend think the request is finished instantly.
        if (function_exists('fastcgi_finish_request')) {
            echo json_encode(['success' => true, 'message' => 'Successfully registered!']);
            
            // Flush all output to the browser
            session_write_close(); 
            fastcgi_finish_request(); 
            // FROM THIS POINT ON, THE USER HAS REFRESHED THEIR PAGE.
        }

        // Step 3: Background tasks (Slow handshakes happen here)
        $nameStmt = $conn->prepare("SELECT First_Name, Last_Name FROM Users WHERE UserID = ?");
        $nameStmt->bind_param('i', $userId);
        $nameStmt->execute();
        $nr = $nameStmt->get_result()->fetch_assoc();
        $studentName = $nr ? trim($nr['First_Name'] . ' ' . $nr['Last_Name']) : 'A student';
        $nameStmt->close();

        notifyInstructor($conn, $classId, $studentName);

        if (!empty($env['N8N_WEBHOOK_STAFF_USER_JOIN'])) {
            notifyStaffUserJoined($conn, $classId, $studentName, $env['N8N_WEBHOOK_STAFF_USER_JOIN']);
        }

        // Fallback for non-FPM environments
        if (!function_exists('fastcgi_finish_request')) {
            sendJson(true, 'Successfully registered!');
        }
    }

} catch (Exception $e) {
    if (in_array($action, ['add', 'add_by_id'])) sendJson(false, $e->getMessage());
    sendAlert("error", $e->getMessage());
}
?>
