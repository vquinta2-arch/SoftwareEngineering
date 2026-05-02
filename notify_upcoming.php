<?php
/**
 * notify_upcoming.php
 * ─────────────────────────────────────────────────────────────────
 * Sprint 4 — User Notifications (Updated for n8n + Gmail API)
 * ─────────────────────────────────────────────────────────────────
 */

require_once 'session_config.php';

// ── Bootstrap ────────────────────────────────────────────────────
$envPath = dirname(__DIR__, 2) . '/.env';
$env = parse_ini_file($envPath);

if (!$env) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: Could not load .env at $envPath\n";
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
    JOIN Facilities     f     ON f.FacilityID      = c.FacilityID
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
    $classID    = (int)$class['ClassID'];
    $classDate  = $class['Class_Date'];
    $startTime  = date('g:i A', strtotime($class['Class_Start_Time']));
    $endTime    = date('g:i A', strtotime($class['Class_End_Time']));
    $title      = $class['Title'];
    $facility   = $class['Facility_Name'];
    $room       = $class['Room_Name'];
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
            continue;
        }
        $checkStmt->close();

        // ── Send to n8n Webhook ────────────────────────────────────────
        $webhookData = [
            "email"         => $email,
            "first_name"    => $firstName,
            "title"         => $title,
            "friendly_date" => $friendlyDate,
            "start_time"    => $startTime,
            "end_time"      => $endTime,
            "facility"      => $facility,
            "room"          => $room,
            "instructor"    => $instructor
        ];

        $ch = curl_init($env['N8N_WEBHOOK_URL']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($webhookData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Success if n8n returns 200 OK
        if ($httpCode >= 200 && $httpCode < 300) {
            // ── Record notification ──
            $insertStmt = $conn->prepare(
                "INSERT IGNORE INTO Notifications_Sent (UserID, ClassID, NotifType)
                 VALUES (?, ?, 'upcoming')"
            );
            $insertStmt->bind_param('ii', $userID, $classID);
            $insertStmt->execute();
            $insertStmt->close();

            echo "[" . date('Y-m-d H:i:s') . "] ✓ Reminded {$email} via n8n\n";
            $notified++;
        } else {
            echo "[" . date('Y-m-d H:i:s') . "] ✗ n8n error ($httpCode) for {$email}\n";
        }
    }
    $usersStmt->close();
}

echo "[" . date('Y-m-d H:i:s') . "] Done. Notified: {$notified}, Skipped: {$skipped}\n";
$conn->close();
