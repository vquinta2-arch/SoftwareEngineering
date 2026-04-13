<?php
/**
 * STAFF DASHBOARD - Instructor View
 * 
 * Purpose: Provides a comprehensive dashboard for instructors to:
 *   - View upcoming classes they're teaching
 *   - See enrolled students for each class
 *   - Manage their work hours/availability
 *   - Access class statistics
 * 
 * Access: Only instructors (verified via Instructors table)
 * Sprint Feature: Staff Management (20 points)
 */

session_start();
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
// AUTHORIZATION CHECK: Verify user has staff access (instructor, admin, or facility manager)
// ─────────────────────────────────────────
require_staff_access();

// ─────────────────────────────────────────
// FETCH INSTRUCTOR PROFILE INFORMATION (for instructors only)
// ─────────────────────────────────────────
// Query the Instructors table to get instructor-specific data (only if user is an instructor)
$instructorStmt = $conn->prepare("SELECT InstructID, Profession, Hours_Start_Time, Hours_End_Time FROM Instructors WHERE UserID = ? AND Status = 'active'");
$instructorStmt->bind_param("i", $userId);
$instructorStmt->execute();
$instructorResult = $instructorStmt->get_result();
$instructor = $instructorResult->fetch_assoc();
$instructorStmt->close();

// Set instructor variables (will be null if user is not an instructor)
$instructorId = $instructor ? $instructor['InstructID'] : null;
$profession = $instructor ? $instructor['Profession'] : 'Staff Member';
$hoursStart = $instructor ? $instructor['Hours_Start_Time'] : '09:00';
$hoursEnd = $instructor ? $instructor['Hours_End_Time'] : '17:00';

// ─────────────────────────────────────────
// FETCH INSTRUCTOR PROFILE INFORMATION
// ─────────────────────────────────────────
// Get user details (name, email, bio, profile photo) for display on dashboard
$userStmt = $conn->prepare("SELECT First_Name, Last_Name, Email, Profile_Bio, Profile_Photo_Path FROM Users WHERE UserID = ? AND Status = 'active'");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();
$userStmt->close();

if (!$user) {
    die("User not found");
}

// Generate user initials for avatar fallback (e.g., "JD" for John Doe)
$initials = strtoupper(substr($user['First_Name'] ?? 'U', 0, 1) . substr($user['Last_Name'] ?? '', 0, 1));
$profilePhotoUrl = '';

// Verify profile photo exists and construct accessible URL
if (!empty($user['Profile_Photo_Path'])) {
    $candidatePhotoPath = str_replace('\\', '/', $user['Profile_Photo_Path']);
    $absolutePhotoPath = __DIR__ . '/' . $candidatePhotoPath;

    // Only display photos from the profile_photos directory for security
    if (strpos($candidatePhotoPath, 'uploads/profile_photos/') === 0 && file_exists($absolutePhotoPath)) {
        $profilePhotoUrl = $candidatePhotoPath . '?v=' . filemtime($absolutePhotoPath);
    }
}

// ─────────────────────────────────────────
// FETCH UPCOMING CLASSES
// ─────────────────────────────────────────
// Retrieve all future classes taught by this instructor with enrollment data
// Uses NOW() to exclude past classes and groups by ClassID to avoid duplicates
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

// Process each class and categorize as today's or future
while ($row = $upcomingResult->fetch_assoc()) {
    // Format dates for user-friendly display (converts database format to readable format)
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_Start_Time']);
    $endTime = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_End_Time']);
    if ($date && $endTime) {
        $row['formatted_date'] = $date->format('M d, Y');
        $row['formatted_time'] = $date->format('g:i A') . ' - ' . $endTime->format('g:i A');
    } else {
        $row['formatted_date'] = $row['Class_Date'];
        $row['formatted_time'] = $row['Class_Start_Time'] . ' - ' . $row['Class_End_Time'];
    }
    
    // Separate today's classes from future classes for better UX
    $classDay = DateTime::createFromFormat('Y-m-d', $row['Class_Date']);
    if ($classDay && $classDay->format('Y-m-d') === $today->format('Y-m-d')) {
        $todayClasses[] = $row;
    } else {
        $futureClasses[] = $row;
    }
}
$upcomingStmt->close();

// ─────────────────────────────────────────
// FETCH ENROLLED STUDENTS FOR EACH CLASS
// ─────────────────────────────────────────
// Build a lookup array: ClassID => [array of enrolled students]
// This allows efficient display of student rosters without multiple queries in the template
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

// Organize students by ClassID for easy template access
while ($row = $studentReservationsResult->fetch_assoc()) {
    $classId = $row['ClassID'];
    if (!isset($studentReservations[$classId])) {
        $studentReservations[$classId] = [];
    }
    $studentReservations[$classId][] = $row;
}
$studentReservationsStmt->close();

// ─────────────────────────────────────────
// CALCULATE STATISTICS FOR DASHBOARD CARDS
// ─────────────────────────────────────────

// Total classes taught (lifetime count for this instructor, only active counts)
$countClassesStmt = $conn->prepare("
    SELECT COUNT(*) as TotalClasses
    FROM Classes
    WHERE InstructID = ? AND Status = 'active'
");
$countClassesStmt->bind_param("i", $instructorId);
$countClassesStmt->execute();
$countClassesResult = $countClassesStmt->get_result();
$countClassesRow = $countClassesResult->fetch_assoc();
$totalClasses = $countClassesRow['TotalClasses'];
$countClassesStmt->close();

// Total unique students enrolled in upcoming classes (only active counts)
$countStudentsStmt = $conn->prepare("
    SELECT COUNT(DISTINCT r.UserID) as TotalStudents
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    INNER JOIN Users u ON r.UserID = u.UserID
    WHERE c.InstructID = ? 
      AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
      AND c.Status = 'active'
      AND u.Status = 'active'
");
$countStudentsStmt->bind_param("i", $instructorId);
$countStudentsStmt->execute();
$countStudentsResult = $countStudentsStmt->get_result();
$countStudentsRow = $countStudentsResult->fetch_assoc();
$totalStudents = $countStudentsRow['TotalStudents'];
$countStudentsStmt->close();

// Close database connection - all data fetching complete
$conn->close();
?>
<!DOCTYPE html>
<!-- 
     STAFF DASHBOARD HTML TEMPLATE
     
     Two-panel layout:
     LEFT PANEL:  Profile card, statistics (upcoming classes, enrolled students, total classes), work hours management
     RIGHT PANEL: Today's classes, upcoming classes with enrolled student rosters
     
     Modal dialog for updating work hours with validation
     Status banner for operation feedback (success/error messages)
-->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="staff_dashboard.css?v=<?php echo file_exists(__DIR__ . '/staff_dashboard.css') ? filemtime(__DIR__ . '/staff_dashboard.css') : time(); ?>">
</head>
<body>
    <?php include 'nav_header.php'; ?>
    <!-- Status Banner - Shows success/error messages -->
    <div id="statusBanner" class="status-banner" role="status" aria-live="polite"></div>
    
    <div class="dashboard-wrapper">
        <!-- LEFT PANEL: Staff Profile + Stats + Availability -->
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
                    <a href="view_all_reservations.php" class="btn btn-primary">
                        <i class="fas fa-list"></i> All Reservations
                    </a>
                    <a href="view_all_users.php" class="btn btn-primary">
                        <i class="fas fa-users"></i> View Users
                    </a>
                    <a href="create_class.php" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Create Class
                    </a>
                    <form method="POST" action="logout.php" style="display:inline;margin-left:8px;">
                        <button type="submit" class="btn btn-secondary">
                            <i class="fas fa-sign-out-alt"></i> Log Out
                        </button>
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

            <!-- Availability Management Card -->
            <div class="availability-card">
                <div class="availability-header">
                    <h2><i class="fas fa-clock"></i> Work Hours</h2>
                </div>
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

        <!-- RIGHT PANEL: Upcoming Classes -->
        <div class="right-panel">
            <!-- Today's Classes -->
            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-sun"></i>
                    <h2>Today's Classes</h2>
                </div>
                <?php if (!empty($todayClasses)): ?>
                    <div class="class-list">
                        <?php foreach ($todayClasses as $class): ?>
                            <div class="class-item">
                                <div class="class-header">
                                    <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                    <span class="class-status"><?php echo $class['Enrolled']; ?>/<?php echo $class['Capacity']; ?> enrolled</span>
                                </div>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name']); ?> • <?php echo htmlspecialchars($class['Room_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo $class['formatted_date']; ?> at <?php echo $class['formatted_time']; ?></p>
                                
                                <!-- Students enrolled in this class -->
                                <?php if (isset($studentReservations[$class['ClassID']]) && !empty($studentReservations[$class['ClassID']])): ?>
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
                                <?php else: ?>
                                    <p class="no-students">No students enrolled yet</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <p>No classes scheduled for today.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Upcoming Classes -->
            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-calendar-check"></i>
                    <h2>Upcoming Classes</h2>
                </div>
                <?php if (!empty($futureClasses)): ?>
                    <div class="class-list">
                        <?php foreach ($futureClasses as $class): ?>
                            <div class="class-item">
                                <div class="class-header">
                                    <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                    <span class="class-status"><?php echo $class['Enrolled']; ?>/<?php echo $class['Capacity']; ?> enrolled</span>
                                </div>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name']); ?> • <?php echo htmlspecialchars($class['Room_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo htmlspecialchars($class['formatted_date']); ?> at <?php echo htmlspecialchars($class['formatted_time']); ?></p>
                                
                                <!-- Students enrolled in this class -->
                                <?php if (isset($studentReservations[$class['ClassID']]) && !empty($studentReservations[$class['ClassID']])): ?>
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
                                <?php else: ?>
                                    <p class="no-students">No students enrolled yet</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <p>No upcoming classes scheduled. <a href="create_class.php">Create a new class!</a></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Availability Management Modal -->
    <div id="availabilityModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-clock"></i> Update Work Hours</h2>
                <button class="modal-close" id="closeAvailabilityModal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="modal-info">Adjust your available hours. Note: You cannot set hours that would invalidate existing reservations.</p>
                <form id="availabilityForm" method="POST" action="update_staff_availability.php">
                    <div class="form-group">
                        <label for="startTime">Start Time</label>
                        <input type="time" id="startTime" name="start_time" value="<?php echo htmlspecialchars($hoursStart); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="endTime">End Time</label>
                        <input type="time" id="endTime" name="end_time" value="<?php echo htmlspecialchars($hoursEnd); ?>" required>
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
        /**
         * MODAL DIALOG MANAGEMENT - Work Hours Editor
         * 
         * Handles user interactions with the availability (work hours) management modal:
         * - Opening modal when "Adjust Hours" button is clicked
         * - Closing modal via X button, Cancel button, or clicking outside the modal
         * - Form submission sends data to update_staff_availability.php
         */
        
        // Get modal and button elements
        const modal = document.getElementById('availabilityModal');
        const openBtn = document.getElementById('openAvailabilityModal');
        const closeBtn = document.getElementById('closeAvailabilityModal');
        const cancelBtn = document.getElementById('cancelAvailabilityBtn');

        // Open modal when "Adjust Hours" button clicked
        openBtn.addEventListener('click', () => {
            modal.style.display = 'flex';
        });

        // Close modal when X button clicked
        closeBtn.addEventListener('click', () => {
            modal.style.display = 'none';
        });

        // Close modal when Cancel button clicked
        cancelBtn.addEventListener('click', () => {
            modal.style.display = 'none';
        });

        // Close modal when user clicks outside the dialog box (on the overlay)
        window.addEventListener('click', (event) => {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        });

        /**
         * STATUS BANNER NOTIFICATION SYSTEM
         * 
         * Displays success/error messages after user actions (e.g., updating hours)
         * Messages are triggered by URL parameters (?status=hours_updated)
         * Banner auto-hides after 4 seconds
         * Cleans URL after displaying message for clean history
         */
        function showStatusBanner() {
            // Read status parameter from URL (set by update_staff_availability.php via redirect)
            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            
            // Exit early if no status parameter
            if (!status) return;
            
            const banner = document.getElementById('statusBanner');
            
            // Map status codes to user-friendly messages and styling
            const messages = {
                'hours_updated': { text: '✓ Work hours updated successfully', type: 'success' },
                'hours_error': { text: '✗ Failed to update work hours', type: 'error' },
                'hours_conflict': { text: '✗ Cannot update hours: would conflict with existing classes', type: 'error' },
                'error': { text: '✗ An error occurred', type: 'error' }
            };
            
            // Display the appropriate message if status code exists
            const data = messages[status];
            if (data) {
                banner.textContent = data.text;
                // Apply CSS classes for styling (is-success, is-error, etc.)
                banner.className = `status-banner is-visible is-${data.type}`;
                
                // Auto-hide banner after 4 seconds for better UX
                setTimeout(() => {
                    banner.classList.remove('is-visible');
                }, 4000);
                
                // Clean URL by removing status parameter (no page reload)
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }
        
        document.addEventListener('DOMContentLoaded', showStatusBanner);
    </script>
</body>
</html>
