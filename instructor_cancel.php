<?php
require_once 'session_config.php';
include 'auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require_staff_access();

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

$userId = (int)$_SESSION['user_id'];
$instStmt = $conn->prepare("SELECT InstructID FROM Instructors WHERE UserID = ? AND Status = 'active'");
$instStmt->bind_param("i", $userId);
$instStmt->execute();
$instructor = $instStmt->get_result()->fetch_assoc();
$instructorId = $instructor ? $instructor['InstructID'] : 0;

$statusMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['execute_cancel'])) {
    $classID = (int)($_POST['ClassID'] ?? 0);
    $reason = trim($_POST['cancel_reason'] ?? '');

    if ($classID > 0 && strlen($reason) >= 10 && $instructorId > 0) {
        
        $sql = "UPDATE Classes 
                SET Status = 'deactivated', 
                    Cancel_Reason = ?, 
                    Cancelled_At = NOW(),
                    Cancelled_By_UserID = ? 
                WHERE ClassID = ? 
                  AND InstructID = ? 
                  AND Status = 'active' 
                LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("siii", $reason, $userId, $classID, $instructorId);
        
        if ($stmt->execute() && $conn->affected_rows > 0) {
            // Keep reservation records and mark them cancelled for analytics/auditing.
            $cancelResStmt = $conn->prepare(
                "UPDATE Reservations
                 SET Status = 'deactivated',
                     Cancel_Reason = ?,
                     Cancelled_At = NOW(),
                     Cancelled_By_UserID = ?
                 WHERE ClassID = ? AND Status = 'active'"
            );
            $cancelResStmt->bind_param("sii", $reason, $userId, $classID);
            $cancelResStmt->execute();
            $cancelResStmt->close();
            
            // FETCH FULL DETAILS (Restored missing fields for n8n)
            $detailStmt = $conn->prepare("
                SELECT c.Title, c.Class_Date, c.Class_Start_Time, f.Facility_Name, fr.Room_Name, 
                       u.Email, u.First_Name, u.Last_Name
                FROM Classes c
                JOIN Facilities f ON f.FacilityID = c.FacilityID
                JOIN FacilityRooms fr ON fr.FacilityRoomID = c.FacilityRoomID
                JOIN Instructors i ON i.InstructID = c.InstructID
                JOIN Users u ON u.UserID = i.UserID
                WHERE c.ClassID = ?
            ");
            $detailStmt->bind_param('i', $classID);
            $detailStmt->execute();
            $classData = $detailStmt->get_result()->fetch_assoc();

            if ($classData) {
                // RESTORED WEBHOOK STRUCTURE
                $webhookData = [
                    "type" => "instructor_cancellation",
                    "class_title" => $classData['Title'],
                    "class_date" => $classData['Class_Date'],
                    "class_start_time" => $classData['Class_Start_Time'],
                    "facility_name" => $classData['Facility_Name'],
                    "room_name" => $classData['Room_Name'],
                    "cancellation_reason" => $reason,
                    "recipients" => []
                ];

                // Add Instructor to recipients (matching your previous working logic)
                $webhookData['recipients'][] = [
                    "email" => $classData['Email'], 
                    "first_name" => $classData['First_Name'], 
                    "last_name" => $classData['Last_Name'], 
                    "role" => "instructor"
                ];

                // Get Enrolled Students
                $uStmt = $conn->prepare("SELECT u.Email, u.First_Name, u.Last_Name FROM Reservations r JOIN Users u ON u.UserID = r.UserID WHERE r.ClassID = ? AND r.Status = 'active'");
                $uStmt->bind_param('i', $classID);
                $uStmt->execute();
                $students = $uStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                foreach ($students as $s) {
                    $webhookData['recipients'][] = [
                        "email" => $s['Email'], "first_name" => $s['First_Name'], "last_name" => $s['Last_Name'], "role" => "student"
                    ];
                }

                if (!empty($webhookData['recipients'])) {
                    $ch = curl_init($env['N8N_WEBHOOK_CLASS_CANCEL']);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($webhookData));
                    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                    curl_exec($ch);
                    curl_close($ch);
                }
            }
            
            header("Location: staff_dashboard.php?status=cancel_success&id=" . $classID);
            exit;
        } else {
            $statusMessage = "Unauthorized or Invalid ID: You can only cancel your own active classes.";
        }
    } else {
        $statusMessage = "Please provide a valid Class ID and a reason (min 10 chars).";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Cancel Class - FitAustin</title>
    <link rel="stylesheet" href="home_page_styles.css">
    <style>
        .portal-container { padding: 120px 20px; max-width: 800px; margin: 0 auto; position: relative; z-index: 1; }
        .glass-panel { background: rgba(255, 255, 255, 0.05); backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.1); padding: 40px; border-radius: 20px; }
        .form-group { margin-bottom: 25px; }
        label { display: block; font-size: 0.75rem; color: rgba(255,255,255,0.6); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 1.2px; font-weight: 600; }
        input, textarea { width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 14px; color: white; font-family: inherit; }
        .btn-cancel-exec { width: 100%; background: linear-gradient(135deg, #f87171, #ef4444); color: white; border: none; padding: 18px; border-radius: 12px; cursor: pointer; font-weight: 700; font-size: 1.1rem; }
        .back-link { display: inline-block; margin-bottom: 25px; color: #38bdf8; text-decoration: none; }
        .error-banner { color: #fecaca; background: rgba(239, 68, 68, 0.15); padding: 15px; border-radius: 10px; border: 1px solid #ef4444; margin-bottom: 20px; }
        .gradient-text { background: linear-gradient(135deg, #f87171, #ef4444); -webkit-background-clip: text; -webkit-text-fill-color: transparent; font-weight: 700; }
    </style>
</head>
<body>
    <div class="gradient-bg">
        <div class="orb orb1"></div><div class="orb orb2"></div>
    </div>
    <main class="portal-container">
        <a href="staff_dashboard.php" class="back-link">← Return to Dashboard</a>
        <div class="glass-panel">
            <h1>Cancel <span class="gradient-text">Class</span></h1>
            <p style="color: rgba(255,255,255,0.6); margin-bottom: 30px;">Enter the Class ID. This notifies students and logs your ID as the canceller.</p>
            <?php if ($statusMessage): ?>
                <div class="error-banner"><?php echo htmlspecialchars($statusMessage); ?></div>
            <?php endif; ?>
            <form method="POST" onsubmit="return confirm('Confirm cancellation? Students will be emailed.');">
                <div class="form-group"><label>Class ID</label><input type="number" name="ClassID" required></div>
                <div class="form-group"><label>Reason</label><textarea name="cancel_reason" rows="4" required></textarea></div>
                <button type="submit" name="execute_cancel" class="btn-cancel-exec">Confirm & Notify</button>
            </form>
        </div>
    </main>
</body>
</html>
