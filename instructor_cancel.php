<?php
session_start();
include 'auth.php';

// Ensure the user is logged in and has staff access
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require_staff_access();

$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

// Fetch Instructor ID based on the logged-in UserID
$userId = (int)$_SESSION['user_id'];
$instStmt = $conn->prepare("SELECT InstructID FROM Instructors WHERE UserID = ? AND Status = 'active'");
$instStmt->bind_param("i", $userId);
$instStmt->execute();
$instructor = $instStmt->get_result()->fetch_assoc();
$instructorId = $instructor ? $instructor['InstructID'] : 0;

$statusType = ''; $statusMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['execute_cancel'])) {
    $classID = (int)($_POST['ClassID'] ?? 0);
    $reason = trim($_POST['cancel_reason'] ?? '');

    if ($classID > 0 && strlen($reason) >= 10 && $instructorId > 0) {
        
        // 1. UPDATE DATABASE (Security Check: Class must belong to this Instructor)
        $sql = "UPDATE Classes SET Status = 'deactivated', Cancel_Reason = ?, Cancelled_At = NOW() 
                WHERE ClassID = ? AND InstructID = ? AND Status = 'active' LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sii", $reason, $classID, $instructorId);
        
        if ($stmt->execute() && $conn->affected_rows > 0) {
            
            // 2. FETCH DETAILS FOR N8N NOTIFICATION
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

                // Add Instructor to recipients
                $webhookData['recipients'][] = [
                    "email" => $classData['Email'], 
                    "first_name" => $classData['First_Name'], 
                    "last_name" => $classData['Last_Name'], 
                    "role" => "instructor"
                ];

                // Add Students to recipients
                $uStmt = $conn->prepare("SELECT u.Email, u.First_Name, u.Last_Name FROM Reservations r JOIN Users u ON u.UserID = r.UserID WHERE r.ClassID = ? AND r.Status = 'active'");
                $uStmt->bind_param('i', $classID);
                $uStmt->execute();
                $students = $uStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                foreach ($students as $s) {
                    $webhookData['recipients'][] = [
                        "email" => $s['Email'], "first_name" => $s['First_Name'], "last_name" => $s['Last_Name'], "role" => "student"
                    ];
                }

                // Send to n8n Webhook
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
            
            // Redirect back to dashboard with success message
            header("Location: staff_dashboard.php?status=cancel_success");
            exit;
        } else {
            $statusType = 'error';
            $statusMessage = "Error: Class not found, already cancelled, or you do not have permission to edit it.";
        }
    } else {
        $statusType = 'error';
        $statusMessage = "Please provide a valid Class ID and a detailed reason (minimum 10 characters).";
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
        .form-group { margin-bottom: 20px; }
        label { display: block; font-size: 0.75rem; color: rgba(255,255,255,0.6); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 1px; }
        input, textarea { width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 12px; color: white; font-family: inherit; }
        .btn-cancel-exec { width: 100%; background: linear-gradient(135deg, #f87171, #ef4444); color: white; border: none; padding: 16px; border-radius: 8px; cursor: pointer; font-weight: bold; font-size: 1rem; margin-top: 10px; }
        .back-link { display: inline-block; margin-bottom: 20px; color: #38bdf8; text-decoration: none; font-size: 0.9rem; }
        .status-msg.error { color: #f87171; background: rgba(248, 113, 113, 0.1); padding: 15px; border-radius: 10px; border: 1px solid #f87171; margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="gradient-bg">
        <div class="orb orb1"></div><div class="orb orb2"></div>
    </div>

    <main class="portal-container">
        <a href="staff_dashboard.php" class="back-link">← Return to Dashboard</a>
        
        <div class="glass-panel">
            <h1>Cancel <span class="gradient-text">Class Session</span></h1>
            <p style="color: rgba(255,255,255,0.6); margin-bottom: 30px;">
                Enter the Class ID and the reason for cancellation. Students will be notified automatically via email.
            </p>

            <?php if ($statusMessage): ?>
                <div class="status-msg <?php echo $statusType; ?>"><?php echo $statusMessage; ?></div>
            <?php endif; ?>

            <form method="POST" onsubmit="return confirm('Are you sure? This will permanently cancel the session and notify all students.');">
                <div class="form-group">
                    <label>Class ID</label>
                    <input type="number" name="ClassID" placeholder="Enter ID (e.g. 104)" required>
                </div>

                <div class="form-group">
                    <label>Reason for Cancellation</label>
                    <textarea name="cancel_reason" rows="5" placeholder="Example: Unexpected instructor illness. This message will be sent to the students." required></textarea>
                </div>

                <button type="submit" name="execute_cancel" class="btn-cancel-exec">Confirm Cancellation</button>
            </form>
        </div>
    </main>
</body>
</html>
