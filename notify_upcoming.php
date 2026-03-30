<?php
/**
 * notify_upcoming.php
 * ─────────────────────────────────────────────────────────────────
 * Sprint 4 — User Notifications
 *
 * Run via cron every minute
 *
 * What it does:
 *   1. Finds all classes starting between 9 and 11 minutes from now
 *   2. For each class, finds every user who has a reservation
 *   3. Skips anyone already notified (Notifications_Sent table)
 *   4. Sends a reminder email and records it so it won't fire again
 * ─────────────────────────────────────────────────────────────────
 */

// ── Bootstrap ────────────────────────────────────────────────────
$envPath = dirname(__DIR__) . '/.env';
$env     = parse_ini_file($envPath);

if (!$env) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: Could not load .env from {$envPath}\n";
    exit(1);
}

$conn = new mysqli(
    $env['DB_HOST'],
    $env['DB_USER'],
    $env['DB_PASS'],
    $env['DB_NAME']
);

if ($conn->connect_error) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: DB connection failed: " . $conn->connect_error . "\n";
    exit(1);
}

$conn->set_charset('utf8mb4');

// ── Find classes starting in 9–11 minutes ────────────────────────
// The 9–11 minute window means even if cron fires a few seconds
// late it still catches the class, and the UNIQUE key on
// Notifications_Sent prevents any duplicate sends.
$upcomingSQL = "
    SELECT
        c.ClassID,
        c.Title,
        c.Class_Date,
        c.Class_Start_Time,
        c.Class_End_Time,
        f.Facility_Name,
        fr.Room_Name,
        CONCAT(u_inst.First_Name, ' ', u_inst.Last_Name) AS Instructor_Name
    FROM Classes c
    JOIN Facilities    f     ON f.FacilityID      = c.FacilityID
    JOIN FacilityRooms fr    ON fr.FacilityRoomID = c.FacilityRoomID
    LEFT JOIN Instructors i  ON i.InstructID      = c.InstructID
    LEFT JOIN Users u_inst   ON u_inst.UserID      = i.UserID
    WHERE TIMESTAMP(c.Class_Date, c.Class_Start_Time)
          BETWEEN DATE_ADD(NOW(), INTERVAL 9 MINUTE)
              AND DATE_ADD(NOW(), INTERVAL 11 MINUTE)
";

$upcomingResult = $conn->query($upcomingSQL);

if (!$upcomingResult || $upcomingResult->num_rows === 0) {
    echo "[" . date('Y-m-d H:i:s') . "] No classes starting in ~10 minutes.\n";
    $conn->close();
    exit(0);
}

$notified = 0;
$skipped  = 0;

while ($class = $upcomingResult->fetch_assoc()) {
    $classID   = (int)$class['ClassID'];
    $classDate = $class['Class_Date'];
    $startTime = formatTime($class['Class_Start_Time']);
    $endTime   = formatTime($class['Class_End_Time']);
    $title     = $class['Title'];
    $facility  = $class['Facility_Name'];
    $room      = $class['Room_Name'];
    $instructor = $class['Instructor_Name'] ?: 'TBA';
    $friendlyDate = date('l, F j, Y', strtotime($classDate));

    // ── Find all users registered for this class ──────────────────
    $usersSQL = "
        SELECT u.UserID, u.First_Name, u.Email
        FROM Reservations r
        JOIN Users u ON u.UserID = r.UserID
        WHERE r.ClassID = ?
    ";
    $usersStmt = $conn->prepare($usersSQL);
    $usersStmt->bind_param('i', $classID);
    $usersStmt->execute();
    $usersResult = $usersStmt->get_result();

    while ($user = $usersResult->fetch_assoc()) {
        $userID    = (int)$user['UserID'];
        $firstName = $user['First_Name'];
        $email     = $user['Email'];

        // ── Check if already notified ─────────────────────────────
        $checkStmt = $conn->prepare(
            "SELECT 1 FROM Notifications_Sent
             WHERE UserID = ? AND ClassID = ? AND NotifType = 'upcoming'"
        );
        $checkStmt->bind_param('ii', $userID, $classID);
        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows > 0) {
            $checkStmt->close();
            $skipped++;
            continue; // Already sent — skip
        }
        $checkStmt->close();

        // ── Send the email ────────────────────────────────────────
        $subject = "⏰ Your FitAustin class starts in 10 minutes!";
        $body    = buildUserReminderEmail($firstName, $title, $friendlyDate, $startTime, $endTime, $facility, $room, $instructor);
        $headers = buildHeaders();

        $sent = mail($email, $subject, $body, $headers);

        if ($sent) {
            // ── Record so we never send this again ────────────────
            $insertStmt = $conn->prepare(
                "INSERT IGNORE INTO Notifications_Sent (UserID, ClassID, NotifType)
                 VALUES (?, ?, 'upcoming')"
            );
            $insertStmt->bind_param('ii', $userID, $classID);
            $insertStmt->execute();
            $insertStmt->close();

            echo "[" . date('Y-m-d H:i:s') . "] ✓ Reminded {$email} about ClassID {$classID} ({$title})\n";
            $notified++;
        } else {
            echo "[" . date('Y-m-d H:i:s') . "] ✗ Failed to email {$email} for ClassID {$classID}\n";
        }
    }

    $usersStmt->close();
}

echo "[" . date('Y-m-d H:i:s') . "] Done. Notified: {$notified}, Skipped (already sent): {$skipped}\n";
$conn->close();
exit(0);


// ── Helpers ──────────────────────────────────────────────────────

function formatTime(string $t): string {
    return date('g:i A', strtotime($t));
}

function buildHeaders(): string {
    return implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: FitAustin <no-reply@fitaustin.com>',
        'X-Mailer: PHP/' . phpversion(),
    ]);
}

function buildUserReminderEmail(
    string $firstName,
    string $title,
    string $date,
    string $start,
    string $end,
    string $facility,
    string $room,
    string $instructor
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
      <h1>⏰ Starting in 10 minutes!</h1>
      <p>Your FitAustin class is almost here</p>
    </div>
    <div class="body">
      <p>Hey {$firstName}! Just a heads-up — your class is starting very soon. Time to get ready!</p>
      <div class="card">
        <div class="class-title">{$title}</div>
        <div class="row">📅 <strong>Date:</strong> {$date}</div>
        <div class="row">🕐 <strong>Time:</strong> {$start} – {$end}</div>
        <div class="row">📍 <strong>Location:</strong> {$facility}</div>
        <div class="row">🚪 <strong>Room:</strong> {$room}</div>
        <div class="row">👤 <strong>Instructor:</strong> {$instructor}</div>
      </div>
      <div class="cta">
        <a href="http://165.227.0.86/Sprint3/profile_dual.php">View My Schedule</a>
      </div>
    </div>
    <div class="footer">
      You're receiving this because you have a reservation at FitAustin.<br>
      © 2026 FitAustin · Austin, TX
    </div>
  </div>
</body>
</html>
HTML;
}
