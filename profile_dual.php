<?php
session_start();

// Require authenticated user; redirect to login if not signed in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.html');
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Hardcoded user for testing
$userId = 1000;

// Load database credentials
$env = parse_ini_file(__DIR__ . '/.env');
if (!$env) {
    die("Failed to load .env file");
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

// Get user info
$userStmt = $conn->prepare("SELECT First_Name, Last_Name, Email FROM Users WHERE UserID = ?");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult->fetch_assoc();
$userStmt->close();

if (!$user) {
    die("User not found");
}

// Get upcoming classes (all)
$upcomingStmt = $conn->prepare("
    SELECT c.ClassID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
    WHERE r.UserID = ? AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
    ORDER BY c.Class_Date, c.Class_Start_Time
");
$upcomingStmt->bind_param("i", $userId);
$upcomingStmt->execute();
$upcomingResult = $upcomingStmt->get_result();
$upcomingClasses = [];
while ($row = $upcomingResult->fetch_assoc()) {
    // CHANGE: Format dates in PHP (not HTML) to prevent code from showing on page
    // Convert DB format (Y-m-d H:i:s) to user-friendly format (M d, Y and g:i A)
    // This ensures dates display correctly on the profile page
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_Start_Time']);
    $endTime = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_End_Time']);
    
    if ($date && $endTime) {
        $row['formatted_date'] = $date->format('M d, Y');
        $row['formatted_time'] = $date->format('g:i A') . ' - ' . $endTime->format('g:i A');
    } else {
        $row['formatted_date'] = $row['Class_Date'];
        $row['formatted_time'] = $row['Class_Start_Time'] . ' - ' . $row['Class_End_Time'];
    }
    $upcomingClasses[] = $row;
}
$upcomingStmt->close();

// Count total completed
$countCompletedStmt = $conn->prepare("
    SELECT COUNT(*) as TotalCompleted
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    WHERE r.UserID = ? AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) < NOW()
");
$countCompletedStmt->bind_param("i", $userId);
$countCompletedStmt->execute();
$countCompletedResult = $countCompletedStmt->get_result();
$countCompletedRow = $countCompletedResult->fetch_assoc();
$totalCompleted = $countCompletedRow['TotalCompleted'];
$countCompletedStmt->close();

// Get past classes (all for scrolling)
$pastStmt = $conn->prepare("
    SELECT c.ClassID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
    FROM Reservations r
    INNER JOIN Classes c ON r.ClassID = c.ClassID
    INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
    WHERE r.UserID = ? AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) < NOW()
    ORDER BY c.Class_Date DESC, c.Class_Start_Time DESC
");
$pastStmt->bind_param("i", $userId);
$pastStmt->execute();
$pastResult = $pastStmt->get_result();
$pastClasses = [];
while ($row = $pastResult->fetch_assoc()) {
    // CHANGE: Format dates in PHP (not HTML) for past classes
    // Same format as upcoming classes for consistency
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_Start_Time']);
    if ($date) {
        $row['formatted_date'] = $date->format('M d, Y');
    } else {
        $row['formatted_date'] = $row['Class_Date'];
    }
    $pastClasses[] = $row;
}
$pastStmt->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="profile_dual.css">
</head>
<body>
    <!-- Status Banner - Shows success/error messages for actions (added/dropped/error) -->
    <!-- Hidden by default, shown via JavaScript when status URL param is present -->
    <div id="statusBanner" class="status-banner" role="status" aria-live="polite"></div>
    
    <div class="dashboard-wrapper">
        <!-- LEFT PANEL: Profile + Stats -->
        <div class="left-panel">
            <div class="profile-card">
                <h1><?php echo htmlspecialchars($user['First_Name']); ?> 👋</h1>
                <p><?php echo htmlspecialchars($user['Email']); ?></p>
                <div class="profile-actions">
                    <a href="inventory_page.php" class="btn btn-primary">
                        <i class="fas fa-dumbbell"></i> Browse Classes
                    </a>
                    <a href="view_all_reservations.html" class="btn btn-primary">
                        <i class="fas fa-list"></i> All Reservations
                    </a>
                </div>
            </div>

            <div class="stats-card">
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                    <div class="stat-info">
                        <h3><?php echo count($upcomingClasses); ?></h3>
                        <p>Upcoming Classes</p>
                    </div>
                </div>
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-trophy"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $totalCompleted; ?></h3>
                        <p>Completed Classes</p>
                    </div>
                </div>
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-fire"></i></div>
                    <div class="stat-info">
                        <h3><?php echo count($upcomingClasses) + $totalCompleted; ?></h3>
                        <p>Total Reservations</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT PANEL: Upcoming + History -->
        <div class="right-panel">
            <!-- Upcoming Classes -->
            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-calendar-check"></i>
                    <h2>Your Next Classes</h2>
                </div>
                <?php if (!empty($upcomingClasses)): ?>
                    <div class="upcoming-list">
                        <?php foreach ($upcomingClasses as $class): ?>
                            <div class="upcoming-item">
                                <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo $class['formatted_date']; ?> at <?php echo $class['formatted_time']; ?></p>
                                <!-- Drop Class button with form submission to manage_class.php -->
                                <!-- Sends: action=drop, classId (instead of className/classDate/facility for simpler handling) -->
                                <div class="item-actions">
                                    <form method="POST" action="manage_class.php" style="display: inline;">
                                        <input type="hidden" name="action" value="drop">
                                        <input type="hidden" name="classId" value="<?php echo $class['ClassID']; ?>">
                                        <button type="submit" class="btn-action btn-drop">
                                            <i class="fas fa-times"></i> Drop Class
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <p>No upcoming classes. <a href="inventory_page.html">Browse classes to get started!</a></p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Class History -->
            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-history"></i>
                    <h2>Class History</h2>
                </div>
                <?php if (!empty($pastClasses)): ?>
                    <div class="history-scroll">
                        <?php foreach ($pastClasses as $class): ?>
                            <div class="history-item">
                                <div class="history-class"><?php echo htmlspecialchars($class['Title']); ?></div>
                                <div class="history-facility"><?php echo htmlspecialchars($class['Facility_Name']); ?></div>
                                <div class="history-date"><?php echo $class['formatted_date']; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <p>No completed classes yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Status banner functionality - displays feedback messages to users
        // Reads status from URL params (?status=dropped, ?status=error, etc.)
        // Called on page load to show appropriate message after user actions
        function showStatusBanner() {
            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            
            if (!status) return; // No status param, don't show banner
            
            const banner = document.getElementById('statusBanner');
            // Map status codes to user-friendly messages and CSS classes
            const messages = {
                'dropped': { text: '✓ Class dropped successfully', type: 'success' },
                'added': { text: '✓ Class added successfully', type: 'success' },
                'duplicate': { text: '⚠ You are already registered for this class', type: 'warning' },
                'full': { text: '✗ Sorry, this class is full', type: 'error' },
                'conflict': { text: '✗ This class conflicts with another reservation', type: 'error' },
                'past': { text: '✗ Cannot register for a past class', type: 'error' },
                'error': { text: '✗ An error occurred', type: 'error' }
            };
            
            const data = messages[status];
            if (data) {
                banner.textContent = data.text;
                // Apply appropriate CSS classes for styling (is-success, is-warning, is-error)
                banner.className = `status-banner is-visible is-${data.type}`;
                
                // Auto-hide banner after 4 seconds for better UX
                setTimeout(() => {
                    banner.classList.remove('is-visible');
                }, 4000);
                
                // Clean URL by removing status param (don't reload page, just update URL)
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }
        
        // Show banner on page load/DOM ready
        document.addEventListener('DOMContentLoaded', showStatusBanner);
    </script>
</body>
</html>
