<?php
/**
 * STAFF DASHBOARD - Instructor View
 * * Purpose: Provides a comprehensive dashboard for instructors to:
 * - View upcoming classes they're teaching
 * - See enrolled students for each class
 * - Manage their work hours/availability
 * - Access class statistics
 * * Access: Only instructors (verified via Instructors table)
 * Sprint Feature: Staff Management (20 points)
 */

require_once 'session_config.php';

include 'auth.php';

// Require authenticated user; redirect to login if not signed in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Use authenticated user from session
$userId = (int) $_SESSION['user_id'];

// Load database credentials from .env file
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die("Failed to load .env file");
}

// Establish database connection
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

// ─────────────────────────────────────────
// AUTHORIZATION CHECK
// ─────────────────────────────────────────
require_staff_access();

// ─────────────────────────────────────────
// FETCH INSTRUCTOR PROFILE INFORMATION
// ─────────────────────────────────────────
$instructorStmt = $conn->prepare("SELECT InstructID, Profession, Hours_Start_Time, Hours_End_Time FROM Instructors WHERE UserID = ? AND Status = 'active'");
$instructorStmt->bind_param("i", $userId);
$instructorStmt->execute();
$instructorResult = $instructorStmt->get_result();
$instructor = $instructorResult->fetch_assoc();
$instructorStmt->close();

$instructorId = $instructor ? $instructor['InstructID'] : null;
$profession = $instructor ? $instructor['Profession'] : 'Staff Member';
$hoursStart = $instructor ? $instructor['Hours_Start_Time'] : '09:00';
$hoursEnd = $instructor ? $instructor['Hours_End_Time'] : '17:00';

// ─────────────────────────────────────────
// FETCH USER PROFILE DETAILS
// ─────────────────────────────────────────
$userStmt = $conn->prepare("SELECT First_Name, Last_Name, Email, Profile_Bio, Profile_Photo_Path FROM Users WHERE UserID = ? AND Status = 'active'");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();
$userStmt->close();

if (!$user) {
    die("User not found");
}

$initials = strtoupper(substr($user['First_Name'] ?? 'U', 0, 1) . substr($user['Last_Name'] ?? '', 0, 1));
$profilePhotoUrl = '';

if (!empty($user['Profile_Photo_Path'])) {
    $candidatePhotoPath = str_replace('\\', '/', $user['Profile_Photo_Path']);
    $absolutePhotoPath = __DIR__ . '/' . $candidatePhotoPath;
    if (strpos($candidatePhotoPath, 'uploads/profile_photos/') === 0 && file_exists($absolutePhotoPath)) {
        $profilePhotoUrl = $candidatePhotoPath . '?v=' . filemtime($absolutePhotoPath);
    }
}

// ─────────────────────────────────────────
// FETCH UPCOMING CLASSES
// ─────────────────────────────────────────
$upcomingStmt = $conn->prepare(
    "SELECT c.ClassID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, 
            f.Facility_Name, fr.Room_Name, c.Capacity,
            COUNT(r.UserID) as Enrolled
     FROM Classes c
     INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
     INNER JOIN FacilityRooms fr ON c.FacilityRoomID = fr.FacilityRoomID
     LEFT JOIN Reservations r ON c.ClassID = r.ClassID
     WHERE c.InstructID = ? 
       AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
       AND c.Status = 'active'
       AND f.Status = 'active'
       AND fr.Status = 'active'
     GROUP BY c.ClassID
     ORDER BY c.Class_Date, c.Class_Start_Time"
);
$upcomingStmt->bind_param("i", $instructorId);
$upcomingStmt->execute();
$upcomingResult = $upcomingStmt->get_result();
$todayClasses = [];
$futureClasses = [];
$today = new DateTime('today');

while ($row = $upcomingResult->fetch_assoc()) {
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_Start_Time']);
    $endTime = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_End_Time']);
    if ($date && $endTime) {
        $row['formatted_date'] = $date->format('M d, Y');
        $row['formatted_time'] = $date->format('g:i A') . ' - ' . $endTime->format('g:i A');
    }
    
    $classDay = DateTime::createFromFormat('Y-m-d', $row['Class_Date']);
    if ($classDay && $classDay->format('Y-m-d') === $today->format('Y-m-d')) {
        $todayClasses[] = $row;
    } else {
        $futureClasses[] = $row;
    }
}
$upcomingStmt->close();

// ─────────────────────────────────────────
// FETCH ENROLLED STUDENTS (Roster)
// ─────────────────────────────────────────
$studentReservationsStmt = $conn->prepare(
    "SELECT DISTINCT r.ClassID, r.UserID, u.First_Name, u.Last_Name, u.Email, c.Class_Date, c.Class_Start_Time
     FROM Reservations r
     INNER JOIN Users u ON r.UserID = u.UserID
     INNER JOIN Classes c ON r.ClassID = c.ClassID
     WHERE c.InstructID = ? 
       AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
       AND c.Status = 'active'
       AND u.Status = 'active'
     ORDER BY c.Class_Date, c.Class_Start_Time, u.First_Name"
);
$studentReservationsStmt->bind_param("i", $instructorId);
$studentReservationsStmt->execute();
$studentReservationsResult = $studentReservationsStmt->get_result();
$studentReservations = [];

while ($row = $studentReservationsResult->fetch_assoc()) {
    $classId = $row['ClassID'];
    if (!isset($studentReservations[$classId])) {
        $studentReservations[$classId] = [];
    }
    $studentReservations[$classId][] = $row;
}
$studentReservationsStmt->close();

// ─────────────────────────────────────────
// CALCULATE STATISTICS
// ─────────────────────────────────────────
$countClassesStmt = $conn->prepare("SELECT COUNT(*) as TotalClasses FROM Classes WHERE InstructID = ? AND Status = 'active'");
$countClassesStmt->bind_param("i", $instructorId);
$countClassesStmt->execute();
$totalClasses = $countClassesStmt->get_result()->fetch_assoc()['TotalClasses'];
$countClassesStmt->close();

$countStudentsStmt = $conn->prepare("
    SELECT COUNT(DISTINCT r.UserID) as TotalStudents
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    INNER JOIN Users u ON r.UserID = u.UserID
    WHERE c.InstructID = ? AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW() AND c.Status = 'active' AND u.Status = 'active'
");
$countStudentsStmt->bind_param("i", $instructorId);
$countStudentsStmt->execute();
$totalStudents = $countStudentsStmt->get_result()->fetch_assoc()['TotalStudents'];
$countStudentsStmt->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="staff_dashboard.css?v=<?php echo time(); ?>">
</head>
<body>
    <?php include 'nav_header.php'; ?>
    <div id="statusBanner" class="status-banner" role="status" aria-live="polite"></div>
    
    <div class="dashboard-wrapper">
        <div class="left-panel">
            <div class="profile-card">
                <div class="profile-avatar-wrap">
                    <?php if (!empty($profilePhotoUrl)): ?>
                        <img src="<?php echo htmlspecialchars($profilePhotoUrl); ?>" alt="Profile Photo" class="profile-avatar">
                    <?php else: ?>
                        <div class="profile-avatar-fallback"><?php echo htmlspecialchars($initials); ?></div>
                    <?php endif; ?>
                </div>
                <h1><?php echo htmlspecialchars($user['First_Name']); ?> 👋</h1>
                <p><?php echo htmlspecialchars($user['Email']); ?></p>
                <p class="user-id"><small>Instructor ID: <?php echo $instructorId; ?></small></p>
                <p class="profession"><i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($profession); ?></p>

                <div class="profile-actions">
                    <a href="profile_dual.php" class="btn btn-primary">
                        <i class="fas fa-user"></i> My Profile
                    </a>
                    <a href="inventory_page.php" class="btn btn-primary">
                        <i class="fas fa-dumbbell"></i> Browse Classes
                    </a>
                    <!-- <a href="view_all_reservations.php" class="btn btn-primary">
                        <i class="fas fa-list"></i> All Reservations -->
                    </a>
                    <!-- <a href="view_all_users.php" class="btn btn-primary">
                        <i class="fas fa-users"></i> View Users -->
                    </a>
                    <a href="create_class.php" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Create Class
                    </a>

                    <form method="POST" action="logout.php" style="display:inline;margin-left:8px;">
                        <button type="submit" class="btn btn-secondary"><i class="fas fa-sign-out-alt"></i> Log Out</button>
                    </form>
                </div>
            </div>

            <div class="stats-card">
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-calendar-days"></i></div>
                    <div class="stat-info">
                        <h3><?php echo count($todayClasses) + count($futureClasses); ?></h3>
                        <p>Upcoming Classes</p>
                    </div>
                </div>
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $totalStudents; ?></h3>
                        <p>Enrolled Students</p>
                    </div>
                </div>
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-briefcase"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $totalClasses; ?></h3>
                        <p>Total Classes</p>
                    </div>
                </div>
            </div>

            <div class="availability-card">
                <div class="availability-header"><h2><i class="fas fa-clock"></i> Work Hours</h2></div>
                <div class="availability-display">
                    <p><strong>Current Hours:</strong></p>
                    <p class="hours-range">
                        <span class="time-start"><?php echo htmlspecialchars($hoursStart); ?></span>
                        <span class="time-separator">→</span>
                        <span class="time-end"><?php echo htmlspecialchars($hoursEnd); ?></span>
                    </p>
                </div>
                <button class="btn btn-secondary btn-sm" id="openAvailabilityModal" style="width: 100%; margin-top: 12px;">
                    <i class="fas fa-edit"></i> Adjust Hours
                </button>
            </div>
        </div>

        <div class="right-panel">
            <div class="panel-section">
                <div class="section-header"><i class="fas fa-sun"></i><h2>Today's Classes</h2></div>
                <?php if (!empty($todayClasses)): ?>
                    <div class="class-list">
                        <?php foreach ($todayClasses as $class): ?>
                            <div class="class-item">
                                <div class="class-header">
                                    <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                    <span class="class-status"><?php echo $class['Enrolled']; ?>/<?php echo $class['Capacity']; ?> enrolled</span>
                                </div>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name'] . ' • ' . $class['Room_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo $class['formatted_date'] . ' at ' . $class['formatted_time']; ?></p>
                                
                                <?php if (isset($studentReservations[$class['ClassID']])): ?>
                                    <div class="students-section">
                                        <p class="students-title">Enrolled Students:</p>
                                        <div class="students-list">
                                            <?php foreach ($studentReservations[$class['ClassID']] as $student): ?>
                                                <div class="student-item">
                                                    <span class="student-name"><?php echo htmlspecialchars($student['First_Name'] . ' ' . $student['Last_Name']); ?></span>
                                                    <span class="student-email"><?php echo htmlspecialchars($student['Email']); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                               <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data"><p>No classes scheduled for today.</p></div>
                <?php endif; ?>
            </div>

            <div class="panel-section">
                <div class="section-header"><i class="fas fa-calendar-check"></i><h2>Upcoming Classes</h2></div>
                <?php if (!empty($futureClasses)): ?>
                    <div class="class-list">
                        <?php foreach ($futureClasses as $class): ?>
                            <div class="class-item">
                                <div class="class-header">
                                    <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                    <span class="class-status"><?php echo $class['Enrolled']; ?>/<?php echo $class['Capacity']; ?> enrolled</span>
                                </div>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name'] . ' • ' . $class['Room_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo $class['formatted_date'] . ' at ' . $class['formatted_time']; ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data"><p>No upcoming classes scheduled.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="availabilityModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-clock"></i> Update Work Hours</h2>
                <button class="modal-close" id="closeAvailabilityModal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="availabilityForm" method="POST" action="update_staff_availability.php">
                    <div class="form-group">
                        <label>Start Time</label>
                        <input type="time" name="start_time" value="<?php echo htmlspecialchars($hoursStart); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>End Time</label>
                        <input type="time" name="end_time" value="<?php echo htmlspecialchars($hoursEnd); ?>" required>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" id="cancelAvailabilityBtn">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Hours</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal Logic
        const modal = document.getElementById('availabilityModal');
        const openBtn = document.getElementById('openAvailabilityModal');
        const closeBtn = document.getElementById('closeAvailabilityModal');
        const cancelBtn = document.getElementById('cancelAvailabilityBtn');

        openBtn.onclick = () => modal.style.display = 'flex';
        closeBtn.onclick = () => modal.style.display = 'none';
        cancelBtn.onclick = () => modal.style.display = 'none';
        window.onclick = (event) => { if (event.target === modal) modal.style.display = 'none'; };

        // Status Banner & Pop-up Notification Logic
        function showStatusBanner() {
            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            const classId = urlParams.get('id'); // ID of the cancelled class
            
            if (!status) return;
            
            const banner = document.getElementById('statusBanner');
            const messages = {
                'hours_updated': { text: '✓ Work hours updated successfully', type: 'success' },
                'hours_error': { text: '✗ Failed to update work hours', type: 'error' },
                'cancel_success': { text: `✓ Success: Class #${classId} has been cancelled.`, type: 'success' },
                'cancel_error': { text: '✗ Error: Could not cancel class.', type: 'error' }
            };
            
            const data = messages[status];
            if (data) {
                // Show browser pop-up for successful cancellation
                if (status === 'cancel_success') {
                    alert(`CONFIRMED: Class #${classId} has been successfully cancelled and students have been notified.`);
                }

                banner.textContent = data.text;
                banner.className = `status-banner is-visible is-${data.type}`;
                setTimeout(() => banner.classList.remove('is-visible'), 4000);
                
                // Clean URL
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }
        document.addEventListener('DOMContentLoaded', showStatusBanner);
    </script>
</body>
</html>
