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
 * Looks up the instructor's email via the Instructors → Users join.
 * Silently skips if no instructor is assigned or email send fails —
 * we never want a notification bug to break the booking flow.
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
        return; // No instructor or no email — silently skip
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

    // Fire and forget — don't let a mail failure crash the booking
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

    // Fetch the student's name upfront — needed for instructor notification
    $nameStmt = $conn->prepare("SELECT First_Name, Last_Name FROM Users WHERE UserID = ?");
    $nameStmt->bind_param('i', $userId);
    $nameStmt->execute();
    $nameResult  = $nameStmt->get_result()->fetch_assoc();
    $nameStmt->close();
    $studentName = $nameResult
        ? trim($nameResult['First_Name'] . ' ' . $nameResult['Last_Name'])
        : 'A student';

    // ── DROP ─────────────────────────────────────────────────────
    // Sprint 5 behavior: keep reservation history by soft-canceling instead of deleting.
    if ($action === 'drop' && $classId) {
        $cancelStmt = $conn->prepare(
            "UPDATE Reservations
             SET Status = 'deactivated',
                 Cancel_Reason = NULL,
                 Cancelled_By_UserID = ?,
                 Cancelled_At = NOW()
             WHERE UserID = ? AND ClassID = ? AND Status = 'active'"
        );
        $cancelStmt->bind_param("iii", $userId, $userId, $classId);

        if ($cancelStmt->execute() && $conn->affected_rows > 0) {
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

    // ── ADD BY ID (calendar_view.php) ────────────────────────────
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

        // Register via stored procedure
        $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
        $insertStmt->bind_param("ii", $userId, $classId);
        $insertStmt->execute();
        $insertStmt->close();

        // ── Notify instructor ─────────────────────────────────────
        notifyInstructor($conn, $classId, $studentName);

        $conn->close();
        sendJson(true, 'Successfully registered!');

    // ── ADD (form-based from inventory_page.php) ─────────────────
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
        $facStmt = $conn->prepare("SELECT FacilityID FROM Facilities WHERE Facility_Name = ? AND Status = 'active'");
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
            "SELECT ClassID FROM Classes
             WHERE Title = ? AND FacilityID = ? AND Class_Date = ? AND Class_Start_Time = ? AND Status = 'active'"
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

            // ── Notify instructor ─────────────────────────────────
            notifyInstructor($conn, $classId, $studentName);

            $conn->close();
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
