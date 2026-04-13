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

// ── Email helpers ────────────────────────────────────────────────
function buildEmailHeaders(): string {
    return implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: FitAustin <no-reply@fitaustin.com>',
        'X-Mailer: PHP/' . phpversion(),
    ]);
}

/**
 * Notify the instructor assigned to a class when a new user books it.
 */
function notifyInstructor(mysqli $conn, int $classID, string $studentName): void {
    $sql = "
        SELECT
            u.Email,
            u.First_Name                                   AS InstructorFirst,
            c.Title,
            c.Class_Date,
            c.Class_Start_Time,
            c.Class_End_Time,
            f.Facility_Name
        FROM Classes c
        JOIN Instructors i ON i.InstructID = c.InstructID
        JOIN Users       u ON u.UserID     = i.UserID
        JOIN Facilities  f ON f.FacilityID = c.FacilityID
        WHERE c.ClassID = ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $classID);
    $stmt->execute();
    $result = $stmt->get_result();
    $row    = $result->fetch_assoc();
    $stmt->close();

    if (!$row || empty($row['Email'])) {
        return; 
    }

    $instructorFirst = $row['InstructorFirst'];
    $email           = $row['Email'];
    $title           = $row['Title'];
    $date            = date('l, F j, Y', strtotime($row['Class_Date']));
    $start           = date('g:i A', strtotime($row['Class_Start_Time']));
    $end             = date('g:i A', strtotime($row['Class_End_Time']));
    $facility        = $row['Facility_Name'];

    $subject = "📋 New booking for your class: {$title}";
    $body    = buildInstructorNotifEmail($instructorFirst, $studentName, $title, $date, $start, $end, $facility);

    @mail($email, $subject, $body, buildEmailHeaders());
}

function buildInstructorNotifEmail(
    string $instructorFirst,
    string $studentName,
    string $title,
    string $date,
    string $start,
    string $end,
    string $facility
): string {
    return <<<HTML
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <style>
    body { font-family: Arial, sans-serif; background: #f0f0fb; margin: 0; padding: 0; }
    .wrapper { max-width: 560px; margin: 40px auto; background: #ffffff;
               border-radius: 12px; overflow: hidden;
               box-shadow: 0 4px 20px rgba(91,79,207,0.15); }
    .header  { background: linear-gradient(135deg, #3b2f8f, #6c63ff);
               padding: 32px 36px; text-align: center; }
    .header h1 { color: #ffffff; font-size: 22px; margin: 0; }
    .header p  { color: rgba(255,255,255,0.8); font-size: 13px; margin: 6px 0 0; }
    .body    { padding: 32px 36px; }
    .body p  { color: #444; font-size: 15px; line-height: 1.6; margin: 0 0 20px; }
    .card    { background: #f4f3fd; border-left: 4px solid #5b4fcf;
               border-radius: 8px; padding: 18px 20px; margin-bottom: 24px; }
    .card .class-title { font-size: 18px; font-weight: bold; color: #3b2f8f; margin-bottom: 10px; }
    .card .row { font-size: 13px; color: #555; margin: 4px 0; }
    .card .row strong { color: #222; }
    .cta     { text-align: center; margin-top: 8px; }
    .cta a   { background: #5b4fcf; color: #ffffff; text-decoration: none;
               padding: 12px 28px; border-radius: 8px; font-size: 14px;
               font-weight: bold; display: inline-block; }
    .footer  { text-align: center; padding: 20px 36px;
               font-size: 11px; color: #aaa; border-top: 1px solid #eee; }
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="header">
      <h1>📋 New Student Booked!</h1>
      <p>Someone just reserved a spot in your class</p>
    </div>
    <div class="body">
      <p>Hey {$instructorFirst}! <strong>{$studentName}</strong> just booked a spot in one of your classes.</p>
      <div class="card">
        <div class="class-title">{$title}</div>
        <div class="row">📅 <strong>Date:</strong> {$date}</div>
        <div class="row">🕐 <strong>Time:</strong> {$start} – {$end}</div>
        <div class="row">📍 <strong>Location:</strong> {$facility}</div>
        <div class="row">🎓 <strong>New Student:</strong> {$studentName}</div>
      </div>
      <div class="cta">
        <a href="staff_dashboard.php">View My Dashboard</a>
      </div>
    </div>
    <div class="footer">
      You're receiving this as a FitAustin instructor.<br>
      © 2026 FitAustin · Austin, TX
    </div>
  </div>
</body>
</html>
HTML;
}

// ════════════════════════════════════════════════════════════════
// Main logic
// ════════════════════════════════════════════════════════════════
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

    // Fetch student's name
    $nameStmt = $conn->prepare("SELECT First_Name, Last_Name FROM Users WHERE UserID = ?");
    $nameStmt->bind_param('i', $userId);
    $nameStmt->execute();
    $nameResult  = $nameStmt->get_result()->fetch_assoc();
    $studentName = $nameResult ? trim($nameResult['First_Name'] . ' ' . $nameResult['Last_Name']) : 'A student';
    $nameStmt->close();

    // ── DROP (SOFT-DELETE) ───────────────────────────────────────
    if ($action === 'drop' && $classId) {
        $reason = trim($_POST['cancel_reason'] ?? '');

        // UPDATED: Now performs a soft-delete (Status = 'deactivated')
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
            $conn->close();
            sendAlert("success", "Successfully cancelled your reservation.");
        } else {
            sendAlert("error", "❌ Could not cancel reservation. It may already be inactive.");
        }

    // ── ADD BY ID (Calendar/Search) ──────────────────────────────
    } elseif ($action === 'add_by_id') {
        $classId = (int)$classId;
        if (!$classId) sendJson(false, 'Missing class ID.');

        // Verify class is in the future
        $checkStmt = $conn->prepare("SELECT ClassID FROM Classes WHERE ClassID = ? AND TIMESTAMP(Class_Date, Class_Start_Time) > NOW()");
        $checkStmt->bind_param('i', $classId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows === 0) {
            sendJson(false, 'Class has already passed or does not exist.');
        }
        $checkStmt->close();

        // CALL Stored Procedure (Handles re-activation automatically)
        $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
        $insertStmt->bind_param("ii", $userId, $classId);
        $insertStmt->execute();
        $insertStmt->close();

        notifyInstructor($conn, $classId, $studentName);
        sendJson(true, 'Successfully registered!');

    // ── ADD (Quick Registration Form) ────────────────────────────
    } elseif ($action === 'add') {
        $className     = trim($_POST['className'] ?? '');
        $classDateTime = $_POST['classDate'] ?? '';
        $facilityName  = trim($_POST['facility'] ?? '');

        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $classDateTime);
        if (!$dt) sendAlert("error", "❌ Invalid date format.");
        
        $date = $dt->format('Y-m-d');
        $time = $dt->format('H:i:s');

        // Find ClassID
        $lookup = $conn->prepare("
            SELECT c.ClassID FROM Classes c 
            JOIN Facilities f ON f.FacilityID = f.FacilityID 
            WHERE c.Title = ? AND f.Facility_Name = ? AND c.Class_Date = ? AND c.Class_Start_Time = ? AND c.Status = 'active'
        ");
        $lookup->bind_param("ssss", $className, $facilityName, $date, $time);
        $lookup->execute();
        $res = $lookup->get_result()->fetch_assoc();
        $lookup->close();

        if ($res) {
            $id = (int)$res['ClassID'];
            $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
            $insertStmt->bind_param("ii", $userId, $id);
            $insertStmt->execute();
            $insertStmt->close();

            notifyInstructor($conn, $id, $studentName);
            sendAlert("success", "Successfully registered!");
        } else {
            sendAlert("error", "❌ Class not found.");
        }
    }

} catch (Exception $e) {
    if (($action ?? '') === 'add_by_id') sendJson(false, $e->getMessage());
    sendAlert("error", $e->getMessage());
}
