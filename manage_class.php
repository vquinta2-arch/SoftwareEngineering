<?php
require_once 'session_config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/gamification.php';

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

function sendJsonPayload(array $payload): void {
    header('Content-Type: application/json');
    echo json_encode($payload);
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
    ensureGamificationSchema($conn);

    // ── DROP ───────────────────────────────────────────────────
    if ($action === 'drop' && $classId) {
        $reason = trim($_POST['cancel_reason'] ?? '');
        $isJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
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
            if ($isJson) {
                $encouragements = [
                    'No problem. Your calendar just got lighter.',
                    'Dropped cleanly. You can jump back in whenever you are ready.',
                    'Reservation released. More room for your next best workout.'
                ];
                $response = [
                    'success' => true,
                    'message' => 'Cancelled successfully.',
                    'reaction' => $encouragements[array_rand($encouragements)],
                    'gamification' => buildGamificationPayload($conn, (int) $userId)
                ];
                sendJsonPayload($response);
            }
            sendAlert("success", "Cancelled successfully.");
        } else {
            if ($isJson) {
                sendJsonPayload([
                    'success' => false,
                    'message' => 'Could not cancel.',
                    'reaction' => 'That class could not be dropped right now. Refresh and try once more.'
                ]);
            }
            sendAlert("error", "Could not cancel.");
        }

    // ── ADD (Optimized: Success First / Background Tasks) ──────
    } elseif ($action === 'add' || $action === 'add_by_id') {
        $preRegistrationProgress = getUserBadgeProgress($conn, (int) $userId);
        
        // If ClassID is missing, try to find it using the search criteria
        if (!$classId && isset($_POST['className'], $_POST['facility'], $_POST['classDate'])) {
            $searchTitle = trim($_POST['className']);
            $searchFacility = trim($_POST['facility']);
            $searchDateTime = trim($_POST['classDate']); // Format: Y-m-d\TH:i

            // Convert datetime-local to DB format
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $searchDateTime);
            if ($dt) {
                $searchDate = $dt->format('Y-m-d');
                $searchTime = $dt->format('H:i:s');

                $findStmt = $conn->prepare("
                    SELECT c.ClassID 
                    FROM Classes c
                    JOIN Facilities f ON c.FacilityID = f.FacilityID
                    WHERE c.Title = ? AND f.Facility_Name = ? AND c.Class_Date = ? AND c.Class_Start_Time = ?
                    LIMIT 1
                ");
                $findStmt->bind_param("ssss", $searchTitle, $searchFacility, $searchDate, $searchTime);
                $findStmt->execute();
                $found = $findStmt->get_result()->fetch_assoc();
                $classId = $found['ClassID'] ?? null;
                $findStmt->close();
            }
        }

        if (!$classId) {
            if (isset($_POST['className'])) {
                sendAlert("error", "❌ Class not found. Please verify the name, facility, and time.");
            }
            sendJson(false, "Error: Missing Class ID.");
        }

        $classId = (int)$classId;

        // Step 1: Immediate Registration in Database
        $insertStmt = $conn->prepare("CALL RegisterForClass(?, ?)");
        $insertStmt->bind_param("ii", $userId, $classId);
        $insertStmt->execute();
        $insertStmt->close();

        $gamification = buildGamificationPayload($conn, (int) $userId);
        $previousUnlockedKeys = array_map(static function (array $badge): string {
            return $badge['key'];
        }, array_filter($preRegistrationProgress['badges'], static function (array $badge): bool {
            return !empty($badge['unlocked']);
        }));
        $newlyUnlocked = array_values(array_filter($gamification['badges'], static function (array $badge) use ($previousUnlockedKeys): bool {
            return !empty($badge['unlocked']) && !in_array($badge['key'], $previousUnlockedKeys, true);
        }));
        $gamification['headline_badge'] = $newlyUnlocked ? $newlyUnlocked[0] : null;

        // Step 2: Immediate Success Response
        $isJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
            || (isset($_POST['action']) && $_POST['action'] === 'add');
        $output = $isJson ? json_encode([
            'success' => true,
            'message' => 'Successfully registered!',
            'reaction' => 'Locked in. Your next class is officially on the calendar.',
            'gamification' => $gamification
        ]) : "";

        if (!$isJson) {
            $_SESSION['alert'] = ["type" => "success", "message" => "Successfully registered!"];
            header("Location: inventory_page.php");
        }

        // --- THE SPEED FIX: CLOSE CONNECTION NOW ---
        // 1. Disable Gzip/Compression (otherwise Content-Length is ignored)
        if (function_exists('apache_setenv')) @apache_setenv('no-gzip', 1);
        @ini_set('zlib.output_compression', 0);

        if (function_exists('fastcgi_finish_request')) {
            if ($isJson) echo $output;
            session_write_close();
            fastcgi_finish_request();
        } else {
            // Universal method: ignore user abort and send Content-Length
            ignore_user_abort(true);
            set_time_limit(0); 
            
            // Clean the buffer
            while (ob_get_level()) ob_end_clean();
            
            ob_start();
            if ($isJson) echo $output;
            $size = ob_get_length();
            
            header("Content-Length: $size");
            header("Connection: close");
            header("Content-Encoding: none");
            
            ob_end_flush();
            flush();
            if (session_id()) session_write_close();
        }

        // --- EVERYTHING BELOW RUNS IN BACKGROUND ---
        try {
            $nameStmt = $conn->prepare("SELECT First_Name, Last_Name FROM Users WHERE UserID = ?");
            $nameStmt->bind_param('i', $userId);
            $nameStmt->execute();
            $nr = $nameStmt->get_result()->fetch_assoc();
            $studentName = $nr ? trim($nr['First_Name'] . ' ' . $nr['Last_Name']) : 'A student';
            $nameStmt->close();

            // Set a small timeout for the mail command if possible
            ini_set('default_socket_timeout', 2);
            notifyInstructor($conn, (int)$classId, $studentName);

            if (!empty($env['N8N_WEBHOOK_STAFF_USER_JOIN'])) {
                notifyStaffUserJoined($conn, (int)$classId, $studentName, $env['N8N_WEBHOOK_STAFF_USER_JOIN']);
            }
        } catch (Exception $bgError) {
            // Silently fail background tasks so user never sees them
        }
    }

} catch (Exception $e) {
    if (in_array($action, ['add', 'add_by_id'])) sendJson(false, $e->getMessage());
    sendAlert("error", $e->getMessage());
}
?>
