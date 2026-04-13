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

// ── Webhook Helper ──────────────────────────────────────────────

/**
 * Sends detailed cancellation data to n8n.
 * Uses LEFT JOINs to prevent script crashes if data is missing.
 */
function notifyStaffCancellation(mysqli $conn, int $classId, string $reason, string $studentName, string $webhookUrl): void {
    $sql = "
        SELECT 
            c.Title, 
            c.Class_Date, 
            c.Class_Start_Time,
            fr.Room_Name, 
            f.Facility_Name,
            u.First_Name AS InstructorFirst,
            u.Last_Name AS InstructorLast,
            u.Email AS InstructorEmail
        FROM Classes c
        LEFT JOIN Facilities f ON c.FacilityID = f.FacilityID
        LEFT JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID
        LEFT JOIN Instructors i ON c.InstructID = i.InstructID
        LEFT JOIN Users u ON i.UserID = u.UserID
        WHERE c.ClassID = ?
    ";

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
    curl_setopt($ch, CURLOPT_TIMEOUT, 3); 
    @curl_exec($ch);
    curl_close($ch);
}

// ── Email helpers ────────────────────────────────────────────────
function buildEmailHeaders(): string {
    return implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: FitAustin <no-reply@fitaustin.com>',
        'X-Mailer: PHP/' . phpversion(),
    ]);
}

function notifyInstructor(mysqli $conn, int $classID, string $studentName): void {
    $sql = "
        SELECT u.Email, u.First_Name AS InstructorFirst, c.Title, c.Class_Date, 
               c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
        FROM Classes c
        JOIN Instructors i ON i.InstructID = c.InstructID
        JOIN Users u ON u.UserID = i.UserID
        JOIN Facilities f ON f.FacilityID = c.FacilityID
        WHERE c.ClassID = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $classID);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row || empty($row['Email'])) return;

    $subject = "📋 New booking for your class: {$row['Title']}";
    $date = date('l, F j, Y', strtotime($row['Class_Date']));
    $start = date('g:i A', strtotime($row['Class_Start_Time']));
    $end = date('g:i A', strtotime($row['Class_End_Time']));

    $body = buildInstructorNotifEmail($row['InstructorFirst'], $studentName, $row['Title'], $date, $start, $end, $row['Facility_Name']);
    @mail($row['Email'], $subject, $body, buildEmailHeaders());
}

function buildInstructorNotifEmail($instructorFirst, $studentName, $title, $date, $start, $end, $facility): string {
    return <<<HTML
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <style>
    body { font-family: Arial, sans-serif; background: #f0f0fb; margin: 0; padding: 0; }
    .wrapper { max-width: 560px; margin: 40px auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(91,79,207,0.15); }
    .header { background: linear-gradient(135deg, #3b2f8f, #6c63ff); padding: 32px 36px; text-align: center; }
    .header h1 { color: #ffffff; font-size: 22px; margin: 0; }
    .body { padding: 32px 36px; }
    .card { background: #f4f3fd; border-left: 4px solid #5b4fcf; border-radius: 8px; padding: 18px 20px; margin-bottom: 24px; }
    .footer { text-align: center; padding: 20px 36px; font-size: 11px; color: #aaa; border-top: 1px solid #eee; }
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="header"><h1>📋 New Student Booked!</h1></div>
    <div class="body">
      <p>Hey {$instructorFirst}! <strong>{$studentName}</strong> just booked your class.</p>
      <div class="card">
        <strong>{$title}</strong><br>📅 {$date}<br>🕐 {$start} – {$end}<br>📍 {$facility}
      </div>
    </div>
    <div class="footer">© 2026 FitAustin</div>
  </div>
</body>
</html>
HTML;
}

// ── Main logic ──────────────────────────────────────────────────
try {
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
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

    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

    $nameStmt = $conn->prepare("SELECT First_Name, Last_Name FROM Users WHERE UserID = ?");
    $nameStmt->bind_param('i', $userId);
    $nameStmt->execute();
    $nameResult = $nameStmt->get_result()->fetch_assoc();
    $studentName = $nameResult ? trim($nameResult['First_Name'] . ' ' . $nameResult['Last_Name']) : 'A student';
    $nameStmt->close();

    // ── DROP ───────────────────────────────────────────────────
    if ($action === 'drop' && $classId) {
        $reason = trim($_POST['cancel_reason'] ?? '');

        $updateStmt = $conn->prepare(
            "UPDATE Reservations 
             SET Status = 'deactivated', 
                 Cancel_Reason = ?, 
                 Cancelled_By_UserID = ?, 
                 Cancelled_At = NOW() 
             WHERE UserID = ? AND ClassID = ? AND Status = 'active'"
        );
        $updateStmt->bind_param("siii", $reason, $userId, $userId, $classId);

        if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {
            
            // Trigger n8n Webhook
            if (!empty($env['N8N_WEBHOOK_STAFF_USER_CANCEL'])) {
                notifyStaffCancellation($conn, (int)$classId, $reason, $studentName, $env['N8N_WEBHOOK_STAFF_USER_CANCEL']);
            }

            $conn->close();
            sendAlert("success", "Successfully cancelled your reservation.");
        } else {
            sendAlert("error", "❌ Could not cancel reservation.");
        }

    // ── ADD BY ID ──────────────────────────────────────────────
    } elseif ($action === 'add_by_id') {
        $classId = (int)$classId;
        if (!$classId) sendJson(false, 'Missing class ID.');

        $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
        $insertStmt->bind_param("ii", $userId, $classId);
        $insertStmt->execute();
        $insertStmt->close();

        notifyInstructor($conn, $classId, $studentName);
        sendJson(true, 'Successfully registered!');
    }

} catch (Exception $e) {
    if (($action ?? '') === 'add_by_id') sendJson(false, $e->getMessage());
    sendAlert("error", $e->getMessage());
}
