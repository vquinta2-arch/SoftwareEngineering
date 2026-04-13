<?php
session_start();

// Require authenticated user; redirect to login if not signed in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Include auth helpers
include 'auth.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Use authenticated user from session
$userId = (int) $_SESSION['user_id'];

// Load database credentials
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
if (!$env) {
    die("Failed to load .env file");
}

$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

// ─────────────────────────────────────────
// CHECK IF USER IS A STAFF MEMBER
// ─────────────────────────────────────────
// Uses is_staff_member() helper from auth.php to determine if current user has staff privileges
// This flag enables/disables the "Staff Dashboard" navigation link in the UI
// Staff roles include: instructors, admins, and facility managers
// See: profile_actions section in HTML for where this is used
$isStaffMember = is_staff_member();
// Separate helper lets us show admin-only controls without granting staff-wide access.
$isAdminUser = is_admin_user();

// Backward-compatible guard: ensure profile fields exist even on older local DBs
$requiredProfileColumns = [
    'Profile_Bio' => 'TEXT NULL',
    'Profile_Photo_Path' => 'VARCHAR(255) NULL'
];

foreach ($requiredProfileColumns as $columnName => $definition) {
    $checkColumnStmt = $conn->prepare(
        "SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'Users'
           AND COLUMN_NAME = ?"
    );
    $checkColumnStmt->bind_param("s", $columnName);
    $checkColumnStmt->execute();
    $checkColumnResult = $checkColumnStmt->get_result();
    $columnExists = $checkColumnResult->num_rows > 0;
    $checkColumnStmt->close();

    if (!$columnExists) {
        $alterSql = "ALTER TABLE Users ADD COLUMN {$columnName} {$definition}";
        if (!$conn->query($alterSql)) {
            die("Failed to prepare profile columns: " . $conn->error);
        }
    }
}

// Handle profile update (bio + optional photo upload)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // Santize the bio to prevent script injection.
    $bio = isset($_POST['profile_bio']) ? trim($_POST['profile_bio']) : '';
    $bio = htmlspecialchars(strip_tags($bio), ENT_QUOTES, 'UTF-8');
    $bioLength = function_exists('mb_strlen') ? mb_strlen($bio, 'UTF-8') : strlen($bio);

    if ($bioLength > 500) {
        header('Location: profile_dual.php?status=profile_too_long');
        exit;
    }

    $currentProfileStmt = $conn->prepare("SELECT Profile_Photo_Path FROM Users WHERE UserID = ?");
    $currentProfileStmt->bind_param("i", $userId);
    $currentProfileStmt->execute();
    $currentProfileResult = $currentProfileStmt->get_result();
    $currentProfile = $currentProfileResult->fetch_assoc();
    $currentProfileStmt->close();

    $newPhotoPath = null;

    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $uploadError = $_FILES['profile_photo']['error'];
        if ($uploadError !== UPLOAD_ERR_OK) {
            switch ($uploadError) {
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    header('Location: profile_dual.php?status=profile_too_large');
                    break;
                case UPLOAD_ERR_PARTIAL:
                    header('Location: profile_dual.php?status=profile_upload_partial');
                    break;
                case UPLOAD_ERR_NO_TMP_DIR:
                    header('Location: profile_dual.php?status=profile_server_tmp');
                    break;
                case UPLOAD_ERR_CANT_WRITE:
                    header('Location: profile_dual.php?status=profile_server_write');
                    break;
                case UPLOAD_ERR_EXTENSION:
                    header('Location: profile_dual.php?status=profile_server_blocked');
                    break;
                default:
                    error_log('Profile upload failed with unknown PHP upload error code: ' . $uploadError);
                    header('Location: profile_dual.php?status=profile_upload_unknown_code');
                    break;
            }
            exit;
        }

        if (!is_uploaded_file($_FILES['profile_photo']['tmp_name'])) {
            error_log('Profile upload failed: tmp file is not recognized as uploaded. tmp_name=' . ($_FILES['profile_photo']['tmp_name'] ?? 'null'));
            header('Location: profile_dual.php?status=profile_upload_not_received');
            exit;
        }

        // configurable maximum file size (bytes).
    // You can change this value or pull from config/env if you need a larger limit.
    $maxUploadSize = 5 * 1024 * 1024; // 5MB default
    if ($_FILES['profile_photo']['size'] > $maxUploadSize) {
        // inform user of the limit in message? we use a generic status for now
        header('Location: profile_dual.php?status=profile_too_large');
        exit;
    }

        $mimeType = '';
        if (function_exists('finfo_open')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($_FILES['profile_photo']['tmp_name']) ?: '';
        } elseif (function_exists('mime_content_type')) {
            $mimeType = mime_content_type($_FILES['profile_photo']['tmp_name']) ?: '';
        } else {
            $imageInfo = @getimagesize($_FILES['profile_photo']['tmp_name']);
            $mimeType = is_array($imageInfo) && isset($imageInfo['mime']) ? $imageInfo['mime'] : '';
        }

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif'
        ];

        if (!isset($allowedTypes[$mimeType])) {
            header('Location: profile_dual.php?status=profile_bad_type');
            exit;
        }

        $uploadDirAbsolute = __DIR__ . '/uploads/profile_photos';
        $uploadDirRelative = 'uploads/profile_photos';

        if (!is_dir($uploadDirAbsolute) && !mkdir($uploadDirAbsolute, 0775, true)) {
            error_log('Profile upload failed: could not create upload dir ' . $uploadDirAbsolute);
            // remind user to create/CHMOD the directory manually if PHP can't.
            header('Location: profile_dual.php?status=profile_upload_dir_create_failed');
            exit;
        }

        if (!is_writable($uploadDirAbsolute)) {
            @chmod($uploadDirAbsolute, 0775);
        }

        if (!is_writable($uploadDirAbsolute)) {
            header('Location: profile_dual.php?status=profile_upload_permission');
            exit;
        }

        $newFileName = 'user_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
        $absoluteTargetFile = $uploadDirAbsolute . '/' . $newFileName;

        if (!move_uploaded_file($_FILES['profile_photo']['tmp_name'], $absoluteTargetFile)) {
            header('Location: profile_dual.php?status=profile_upload_move_failed');
            exit;
        }

        $newPhotoPath = $uploadDirRelative . '/' . $newFileName;

        if (!empty($currentProfile['Profile_Photo_Path'])) {
            $oldPhotoPath = str_replace('\\', '/', $currentProfile['Profile_Photo_Path']);
            $oldAbsolutePath = __DIR__ . '/' . $oldPhotoPath;
            if (strpos($oldPhotoPath, 'uploads/profile_photos/') === 0 && file_exists($oldAbsolutePath)) {
                @unlink($oldAbsolutePath);
            }
        }
    }

    if ($newPhotoPath !== null) {
        $updateProfileStmt = $conn->prepare("UPDATE Users SET Profile_Bio = ?, Profile_Photo_Path = ? WHERE UserID = ?");
        $updateProfileStmt->bind_param("ssi", $bio, $newPhotoPath, $userId);
    } else {
        $updateProfileStmt = $conn->prepare("UPDATE Users SET Profile_Bio = ? WHERE UserID = ?");
        $updateProfileStmt->bind_param("si", $bio, $userId);
    }

    if (!$updateProfileStmt->execute()) {
        $updateProfileStmt->close();
        header('Location: profile_dual.php?status=profile_error');
        exit;
    }

    $updateProfileStmt->close();
    header('Location: profile_dual.php?status=profile_updated');
    exit;
}

// Get user info
$userStmt = $conn->prepare("SELECT First_Name, Last_Name, Email, Profile_Bio, Profile_Photo_Path FROM Users WHERE UserID = ?");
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

// Get all upcoming/future classes; we'll split into today vs later
$upcomingStmt = $conn->prepare(
    "SELECT c.ClassID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
     FROM Reservations r
     INNER JOIN Classes c ON r.ClassID = c.ClassID
     INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
     WHERE r.UserID = ? AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW()
     ORDER BY c.Class_Date, c.Class_Start_Time
    "
);
$upcomingStmt->bind_param("i", $userId);
$upcomingStmt->execute();
$upcomingResult = $upcomingStmt->get_result();
$todayClasses = [];
$futureClasses = [];
$today = new DateTime('today');
while ($row = $upcomingResult->fetch_assoc()) {
    // format dates for display
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_Start_Time']);
    $endTime = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_End_Time']);
    if ($date && $endTime) {
        $row['formatted_date'] = $date->format('M d, Y');
        $row['formatted_time'] = $date->format('g:i A') . ' - ' . $endTime->format('g:i A');
    } else {
        $row['formatted_date'] = $row['Class_Date'];
        $row['formatted_time'] = $row['Class_Start_Time'] . ' - ' . $row['Class_End_Time'];
    }
    // categorize
    $classDay = DateTime::createFromFormat('Y-m-d', $row['Class_Date']);
    if ($classDay && $classDay->format('Y-m-d') === $today->format('Y-m-d')) {
        $todayClasses[] = $row;
    } else {
        $futureClasses[] = $row;
    }
}
$upcomingStmt->close();

// Count total completed from Reservation_History
$countCompletedStmt = $conn->prepare("
    SELECT COUNT(*) as TotalCompleted
    FROM Reservation_History
    WHERE UserID = ?
");
$countCompletedStmt->bind_param("i", $userId);
$countCompletedStmt->execute();
$countCompletedResult = $countCompletedStmt->get_result();
$countCompletedRow = $countCompletedResult->fetch_assoc();
$totalCompleted = $countCompletedRow['TotalCompleted'];
$countCompletedStmt->close();

// Get past classes from Reservation_History (all for scrolling)
$pastStmt = $conn->prepare("
    SELECT Class_Title, Class_Date, Class_Start_Time, Class_End_Time, Facility_Name, Instructor_FName, Instructor_LName
    FROM Reservation_History
    WHERE UserID = ?
    ORDER BY Class_Date DESC, Class_Start_Time DESC
");
$pastStmt->bind_param("i", $userId);
$pastStmt->execute();
$pastResult = $pastStmt->get_result();
$pastClasses = [];
while ($row = $pastResult->fetch_assoc()) {
    // Format dates in PHP for consistency with upcoming classes
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $row['Class_Date'] . ' ' . $row['Class_Start_Time']);
    if ($date) {
        $row['formatted_date'] = $date->format('M d, Y');
        $row['formatted_time'] = $date->format('g:i A');
    } else {
        $row['formatted_date'] = $row['Class_Date'];
        $row['formatted_time'] = $row['Class_Start_Time'];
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
    <link rel="stylesheet" href="profile_dual.css?v=<?php echo file_exists(__DIR__ . '/profile_dual.css') ? filemtime(__DIR__ . '/profile_dual.css') : time(); ?>">
</head>
<body>
    <!-- Status Banner - Shows success/error messages for actions (added/dropped/error) -->
    <!-- Hidden by default, shown via JavaScript when status URL param is present -->
    <div id="statusBanner" class="status-banner" role="status" aria-live="polite"></div>
    
    <div class="dashboard-wrapper">
        <!-- LEFT PANEL: Profile + Stats -->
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
                <p class="user-id"><small>ID: <?php echo $userId; ?></small></p>

                <form method="POST" action="profile_dual.php" enctype="multipart/form-data" class="profile-edit-form">
                    <label for="profile_photo" class="btn btn-secondary btn-upload-photo">
                        <i class="fas fa-camera"></i> Change Photo
                    </label>
                    <input
                        type="file"
                        id="profile_photo"
                        name="profile_photo"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        class="file-input-hidden"
                        hidden
                    >
                    <span class="photo-file-name" id="photoFileName">No file selected</span>

                    <label for="profile_bio" class="bio-label">Biography</label>
                    <textarea
                        id="profile_bio"
                        name="profile_bio"
                        maxlength="500"
                        placeholder="Tell others a little about yourself..."
                        class="bio-textarea"
                    ><?php echo htmlspecialchars($user['Profile_Bio'] ?? ''); ?></textarea>

                    <button type="submit" name="update_profile" value="1" class="btn btn-primary profile-save-btn">
                        <i class="fas fa-save"></i> Save Profile
                    </button>
                </form>

                <div class="profile-actions">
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
                    <?php if ($isAdminUser): ?>
                    <!-- Admin-only entry point for consolidated tooling and destructive actions. -->
                    <a href="unified_admin.php" class="btn btn-primary" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); margin-top: 8px;">
                        <i class="fas fa-layer-group"></i> Unified Admin
                    </a>
                    <a href="admin_delete_assets.php" class="btn btn-primary" style="background: linear-gradient(135deg, #dd6b20, #c05621); margin-top: 8px;">
                        <i class="fas fa-trash"></i> Delete Assets (Admin)
                    </a>
                    <?php endif; ?>
                    
                    <!-- STAFF DASHBOARD LINK - Conditional display for staff members -->
                    <!-- Shows "Staff Dashboard" link if user has staff privileges (instructor, admin, facility manager) -->
                    <!-- Navigates to staff_dashboard.php where staff can view/manage classes and schedules -->
                    <?php if ($isStaffMember): ?>
                    <a href="staff_dashboard.php" class="btn btn-primary" style="background: linear-gradient(135deg, #48bb78, #38a169); margin-top: 8px;">
                        <i class="fas fa-chalkboard-user"></i> Staff Dashboard
                    </a>
                    <?php endif; ?>
                    
                    <form method="POST" action="logout.php" style="display:inline;margin-left:8px;">
                        <button type="submit" class="btn btn-secondary">
                            <i class="fas fa-sign-out-alt"></i> Log Out
                        </button>
                    </form>
                </div>
            </div>

            <div class="stats-card">
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                    <div class="stat-info">
                        <h3><?php echo count($todayClasses) + count($futureClasses); ?></h3>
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
                        <h3><?php echo count($todayClasses) + count($futureClasses) + $totalCompleted; ?></h3>
                        <p>Total Reservations</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT PANEL: Today's / Upcoming / History -->
        <div class="right-panel">
            <!-- Today's Classes -->
            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-sun"></i>
                    <h2>Today's Classes</h2>
                </div>
                <?php if (!empty($todayClasses)): ?>
                    <div class="upcoming-list">
                        <?php foreach ($todayClasses as $class): ?>
                            <div class="upcoming-item">
                                <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo $class['formatted_date']; ?> at <?php echo $class['formatted_time']; ?></p>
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
                    <div class="upcoming-list">
                        <?php foreach ($futureClasses as $class): ?>
                            <div class="upcoming-item">
                                <h3><?php echo htmlspecialchars($class['Title']); ?></h3>
                                <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($class['Facility_Name']); ?></p>
                                <p><i class="far fa-calendar"></i> <?php echo htmlspecialchars($class['formatted_date']); ?> at <?php echo htmlspecialchars($class['formatted_time']); ?></p>
                                <!-- Drop Class button with form submission to manage_class.php -->
                                <!-- Sends: action=drop, classId (instead of className/classDate/facility for simpler handling) -->
                                <div class="item-actions">
                                    <form method="POST" action="manage_class.php" style="display: inline;">
                                        <input type="hidden" name="action" value="drop">
                                        <input type="hidden" name="classId" value="<?php echo htmlspecialchars($class['ClassID']); ?>">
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
                        <p>No upcoming classes. <a href="inventory_page.php">Browse classes to get started!</a></p>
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
                                <div class="history-class"><?php echo htmlspecialchars($class['Class_Title']); ?></div>
                                <div class="history-facility"><?php echo htmlspecialchars($class['Facility_Name']); ?></div>
                                <div class="history-date"><?php echo htmlspecialchars($class['formatted_date']); ?></div>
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
                'profile_updated': { text: '✓ Profile updated successfully', type: 'success' },
                'duplicate': { text: '⚠ You are already registered for this class', type: 'warning' },
                'profile_too_long': { text: '⚠ Bio must be 500 characters or less', type: 'warning' },
                'profile_too_large': { text: '⚠ Photo must be less than the configured limit (default 5MB)', type: 'warning' },
                'profile_bad_type': { text: '⚠ Use JPG, PNG, WEBP, or GIF for profile photo', type: 'warning' },
                'profile_upload_partial': { text: '✗ Upload was interrupted. Please try again.', type: 'error' },
                'profile_server_tmp': { text: '✗ Server temp folder is missing for uploads', type: 'error' },
                'profile_server_write': { text: '✗ Server could not write uploaded file', type: 'error' },
                'profile_server_blocked': { text: '✗ Upload blocked by server extension settings', type: 'error' },
                'profile_upload_unknown_code': { text: '✗ Server returned unknown upload error code', type: 'error' },
                'profile_upload_not_received': { text: '✗ Server did not receive uploaded file correctly', type: 'error' },
                'profile_upload_dir_create_failed': { text: '✗ Server cannot create upload folder. Ensure uploads/profile_photos exists and is writable (chmod 775)', type: 'error' }, //getting error creating upload directory
                'profile_upload_permission': { text: '✗ Upload folder permission denied on server', type: 'error' },
                'profile_upload_move_failed': { text: '✗ Server failed to move uploaded photo', type: 'error' },
                'full': { text: '✗ Sorry, this class is full', type: 'error' },
                'conflict': { text: '✗ This class conflicts with another reservation', type: 'error' },
                'past': { text: '✗ Cannot register for a past class', type: 'error' },
                'profile_upload_error': { text: '✗ Failed to upload profile photo', type: 'error' },
                'profile_error': { text: '✗ Failed to update profile', type: 'error' },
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
        document.addEventListener('DOMContentLoaded', () => {
            showStatusBanner();

            const fileInput = document.getElementById('profile_photo');
            const fileLabel = document.querySelector('.btn-upload-photo');
            const fileNameText = document.getElementById('photoFileName');

            if (fileInput && fileLabel) {
                fileInput.addEventListener('change', () => {
                    if (fileInput.files && fileInput.files.length > 0) {
                        fileLabel.innerHTML = `<i class="fas fa-camera"></i> ${fileInput.files[0].name}`;
                        if (fileNameText) {
                            fileNameText.textContent = fileInput.files[0].name;
                        }
                    } else {
                        fileLabel.innerHTML = '<i class="fas fa-camera"></i> Change Photo';
                        if (fileNameText) {
                            fileNameText.textContent = 'No file selected';
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>
