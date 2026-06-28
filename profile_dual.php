<?php
require_once 'session_config.php';

// Require authenticated user; redirect to login if not signed in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Include auth helpers
include 'auth.php';
require_once __DIR__ . '/gamification.php';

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

ensureGamificationSchema($conn);

// ─────────────────────────────────────────
// AUTHENTICATION & ROLE CHECKS
// ─────────────────────────────────────────
$isStaffMember = is_staff_member();
// FIXED: Ensuring variable is defined and boolean
$isAdminUser = (bool)is_admin_user(); 

// Backward-compatible guard: ensure profile fields exist
$requiredProfileColumns = [
    'Profile_Bio' => 'TEXT NULL',
    'Profile_Photo_Path' => 'VARCHAR(255) NULL'
];

foreach ($requiredProfileColumns as $columnName => $definition) {
    $checkColumnStmt = $conn->prepare(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Users' AND COLUMN_NAME = ?"
    );
    $checkColumnStmt->bind_param("s", $columnName);
    $checkColumnStmt->execute();
    $checkColumnResult = $checkColumnStmt->get_result();
    $columnExists = $checkColumnResult->num_rows > 0;
    $checkColumnStmt->close();

    if (!$columnExists) {
        $conn->query("ALTER TABLE Users ADD COLUMN {$columnName} {$definition}");
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $bio = isset($_POST['profile_bio']) ? trim($_POST['profile_bio']) : '';
    $bio = htmlspecialchars(strip_tags($bio), ENT_QUOTES, 'UTF-8');
    
    $newPhotoPath = null;
    $photoUploadAttempted = isset($_FILES['profile_photo']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $photoUploadFailed = false;
    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
        $uploadDirRelative = 'uploads/profile_photos';
        $uploadDirAbsolute = __DIR__ . '/' . $uploadDirRelative;
        $imageInfo = @getimagesize($_FILES['profile_photo']['tmp_name']);
        
        if (!is_dir($uploadDirAbsolute)) mkdir($uploadDirAbsolute, 0775, true);

        if ($imageInfo !== false) {
            $extensionMap = [
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_GIF => 'gif',
                IMAGETYPE_WEBP => 'webp'
            ];
            $imageType = $imageInfo[2] ?? null;

            if (isset($extensionMap[$imageType])) {
                $newFileName = 'user_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $extensionMap[$imageType];
                $newPhotoPath = $uploadDirRelative . '/' . $newFileName;
                $destinationPath = __DIR__ . '/' . $newPhotoPath;

                if (!move_uploaded_file($_FILES['profile_photo']['tmp_name'], $destinationPath)) {
                    $newPhotoPath = null;
                    $photoUploadFailed = true;
                }
            } else {
                $photoUploadFailed = true;
            }
        } else {
            $photoUploadFailed = true;
        }
    } elseif ($photoUploadAttempted) {
        $photoUploadFailed = true;
    }

    if ($newPhotoPath) {
        $stmt = $conn->prepare("UPDATE Users SET Profile_Bio = ?, Profile_Photo_Path = ? WHERE UserID = ?");
        $stmt->bind_param("ssi", $bio, $newPhotoPath, $userId);
    } else {
        $stmt = $conn->prepare("UPDATE Users SET Profile_Bio = ? WHERE UserID = ?");
        $stmt->bind_param("si", $bio, $userId);
    }
    $stmt->execute();
    $stmt->close();
    $status = $photoUploadAttempted && $photoUploadFailed ? 'profile_photo_failed' : 'profile_updated';
    header('Location: profile_dual.php?status=' . $status);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_goal'])) {
    $goal = max(1, min(31, (int) ($_POST['monthly_attendance_goal'] ?? 8)));
    $goalStmt = $conn->prepare("UPDATE Users SET Monthly_Attendance_Goal = ? WHERE UserID = ?");
    $goalStmt->bind_param("ii", $goal, $userId);
    $goalStmt->execute();
    $goalStmt->close();

    header('Location: profile_dual.php?status=goal_updated');
    exit;
}

// Get user info
$userStmt = $conn->prepare("SELECT First_Name, Last_Name, Email, Profile_Bio, Profile_Photo_Path FROM Users WHERE UserID = ?");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if (!$user) die("User not found");

$initials = strtoupper(substr($user['First_Name'] ?? 'U', 0, 1) . substr($user['Last_Name'] ?? '', 0, 1));
$profilePhotoUrl = '';

if (!empty($user['Profile_Photo_Path'])) {
    $candidatePhotoPath = str_replace('\\', '/', $user['Profile_Photo_Path']);
    $absolutePhotoPath = __DIR__ . '/' . $candidatePhotoPath;
    if (strpos($candidatePhotoPath, 'uploads/profile_photos/') === 0 && file_exists($absolutePhotoPath)) {
        $profilePhotoUrl = $candidatePhotoPath . '?v=' . filemtime($absolutePhotoPath);
    }
}

// Get upcoming classes
$upcomingStmt = $conn->prepare(
    "SELECT c.ClassID, c.Title, c.Class_Date, c.Class_Start_Time, c.Class_End_Time, f.Facility_Name
     FROM Reservations r
     INNER JOIN Classes c ON r.ClassID = c.ClassID
     INNER JOIN Facilities f ON c.FacilityID = f.FacilityID
     WHERE r.UserID = ? AND r.Status = 'active' AND TIMESTAMP(c.Class_Date, c.Class_Start_Time) >= NOW() AND c.Status = 'active'
     ORDER BY c.Class_Date, c.Class_Start_Time"
);
$upcomingStmt->bind_param("i", $userId);
$upcomingStmt->execute();
$res = $upcomingStmt->get_result();
$todayClasses = []; $futureClasses = [];
$todayStr = date('Y-m-d');

while ($row = $res->fetch_assoc()) {
    $row['formatted_date'] = date('M d, Y', strtotime($row['Class_Date']));
    $row['formatted_time'] = date('g:i A', strtotime($row['Class_Start_Time']));
    if ($row['Class_Date'] === $todayStr) $todayClasses[] = $row;
    else $futureClasses[] = $row;
}
$upcomingStmt->close();

// Completed classes count
$countStmt = $conn->prepare("SELECT COUNT(*) as cnt FROM Reservation_History WHERE UserID = ?");
$countStmt->bind_param("i", $userId);
$countStmt->execute();
$totalCompleted = $countStmt->get_result()->fetch_assoc()['cnt'];
$countStmt->close();

$badgeProgress = getUserBadgeProgress($conn, $userId);
$progressSummary = getUserProgressSummary($conn, $userId);
$monthlyStats = $progressSummary['monthly'];
$badges = $progressSummary['badges'];
$upcomingTotal = count($todayClasses) + count($futureClasses);
$badgeCount = $progressSummary['badge_count'];
$xpTotal = $progressSummary['xp_total'];
$level = $progressSummary['level'];
$streakDays = $progressSummary['current_streak'];
$rankLabel = $progressSummary['rank_label'];

$badgeThemes = [
    'first_class' => ['emoji' => '🌱', 'tone' => 'mint', 'tag' => 'Starter', 'mascot' => '🐰', 'ribbon' => 'Tiny Bloom', 'spark' => '💚'],
    'momentum' => ['emoji' => '⚡', 'tone' => 'sky', 'tag' => 'Energy', 'mascot' => '🐱', 'ribbon' => 'Zoom Mode', 'spark' => '💙'],
    'goal_crusher' => ['emoji' => '🏆', 'tone' => 'sun', 'tag' => 'Goal', 'mascot' => '🐻', 'ribbon' => 'Gold Cup', 'spark' => '💛'],
    'regular' => ['emoji' => '🔥', 'tone' => 'peach', 'tag' => 'Streak', 'mascot' => '🦊', 'ribbon' => 'Hot Steps', 'spark' => '🧡'],
    'stacked_schedule' => ['emoji' => '🗓️', 'tone' => 'berry', 'tag' => 'Planner', 'mascot' => '🐼', 'ribbon' => 'Booked Up', 'spark' => '💜'],
    'crowd_favorite' => ['emoji' => '⭐', 'tone' => 'gold', 'tag' => 'Rated', 'mascot' => '🦄', 'ribbon' => 'Sparkle Win', 'spark' => '🩷']
];

// Handle Rating Submission from Dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rate_class_dashboard'])) {
    $classId = (int)$_POST['class_id'];
    $rating = (int)$_POST['rating'];
    try {
        $stmt = $conn->prepare("CALL RateReservation(?, ?, ?)");
        $stmt->bind_param("iii", $userId, $classId, $rating);
        $stmt->execute();
        $stmt->close();
        header('Location: profile_dual.php?status=rated');
        exit;
    } catch (Exception $e) {}
}

// Fetch all history records for the scrollable showcase
$allHistory = [];
$checkCols = $conn->query("SHOW COLUMNS FROM Reservation_History LIKE 'ClassID'");
if ($checkCols && $checkCols->num_rows > 0) {
    $historyStmt = $conn->prepare("SELECT Class_Title, Facility_Name, Class_Date, Rating, ClassID FROM Reservation_History WHERE UserID = ? ORDER BY Class_Date DESC");
    $historyStmt->bind_param("i", $userId);
    $historyStmt->execute();
    $historyRes = $historyStmt->get_result();
    while ($h = $historyRes->fetch_assoc()) {
        $h['formatted_date'] = date('M d, Y', strtotime($h['Class_Date']));
        $allHistory[] = $h;
    }
    $historyStmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Press+Start+2P&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="profile_dual.css">
</head>
<body> 
    <?php include 'nav_header.php'; ?>
    <div id="statusBanner" class="status-banner" role="status" aria-live="polite"></div>
    
    <div class="dashboard-wrapper">
        <div class="left-panel">
            <div class="profile-card">
                <div class="profile-card-frame frame-top-left"></div>
                <div class="profile-card-frame frame-bottom-right"></div>
                <div class="profile-hero-row">
                    <div class="profile-avatar-wrap profile-avatar-demo-wrap">
                        <?php if ($profilePhotoUrl): ?>
                            <img src="<?php echo htmlspecialchars($profilePhotoUrl); ?>" alt="Profile" class="profile-avatar" id="profileAvatarPreview">
                        <?php else: ?>
                            <img src="" alt="Profile" class="profile-avatar is-hidden" id="profileAvatarPreview">
                            <div class="profile-avatar-fallback profile-avatar-demo" id="profileAvatarFallback"><?php echo $initials; ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="profile-hero-copy">
                        <h1><?php echo htmlspecialchars($user['First_Name'] . ' ' . ($user['Last_Name'] ?? '')); ?></h1>
                        <p class="profile-level-text">Level <?php echo $level; ?></p>
                        <p><?php echo htmlspecialchars($user['Email']); ?></p>
                    </div>
                </div>

                <div class="profile-power-grid">
                    <div class="power-chip">
                        <span class="power-chip-icon">✨</span>
                        <div>
                            <strong><?php echo $xpTotal; ?> XP</strong>
                            <span>Total XP</span>
                        </div>
                    </div>
                    <div class="power-chip">
                        <span class="power-chip-icon">🥉</span>
                        <div>
                            <strong><?php echo htmlspecialchars($rankLabel); ?></strong>
                            <span>Rank</span>
                        </div>
                    </div>
                    <div class="power-chip">
                        <span class="power-chip-icon">🎖️</span>
                        <div>
                            <strong><?php echo $badgeCount; ?> Badges</strong>
                            <span>Unlocked</span>
                        </div>
                    </div>
                    <div class="power-chip">
                        <span class="power-chip-icon">🔥</span>
                        <div>
                            <strong><?php echo $streakDays; ?> Days</strong>
                            <span>Streak</span>
                        </div>
                    </div>
                </div>

                <form method="POST" enctype="multipart/form-data" class="profile-edit-form">
                    <label for="profile_photo" class="btn btn-secondary btn-upload-photo"><i class="fas fa-camera"></i> Change Photo</label>
                    <input type="file" id="profile_photo" name="profile_photo" class="file-input-hidden" accept="image/png,image/jpeg,image/gif,image/webp">
                    <p class="photo-file-name" id="photoFileName">PNG, JPG, GIF, or WebP</p>
                    <textarea name="profile_bio" maxlength="500" class="bio-textarea"><?php echo htmlspecialchars($user['Profile_Bio'] ?? ''); ?></textarea>
                    <button type="submit" name="update_profile" class="btn btn-primary"><i class="fas fa-save"></i> Save Profile</button>
                </form>

                <div class="profile-actions">
                    <a href="inventory_page.php" class="btn btn-primary"><i class="fas fa-dumbbell"></i> Browse Classes</a>
                    
                    <?php if ($isStaffMember): ?>
                        <a href="staff_dashboard.php" class="btn btn-primary" style="background: linear-gradient(135deg, #48bb78, #38a169); margin-top: 8px;">
                            <i class="fas fa-chalkboard-user"></i> Staff Dashboard
                        </a>
                    <?php endif; ?>

                    <?php if ($isAdminUser): ?>
                        <a href="admin_unified_portal.php" class="btn btn-primary" style="background: linear-gradient(135deg, #6366f1, #4f46e5); margin-top: 8px;">
                            <i class="fas fa-rocket"></i> Unified Admin Portal
                        </a>
                    <?php endif; ?>
                    
                    <form method="POST" action="logout.php" style="display:inline;">
                        <button type="submit" class="btn btn-secondary" style="margin-top:8px; width:100%"><i class="fas fa-sign-out-alt"></i> Log Out</button>
                    </form>
                </div>
            </div>

            <div class="stats-card">
                <div class="stats-grid">
                    <div class="stat stat-tile">
                        <h3><?php echo $upcomingTotal; ?></h3>
                        <p>Upcoming</p>
                    </div>
                    <div class="stat stat-tile">
                        <h3><?php echo $totalCompleted; ?></h3>
                        <p>Completed</p>
                        <a href="view_history.php" class="stat-link">View History</a>
                    </div>
                    <div class="stat stat-tile">
                        <h3><?php echo $badgeCount; ?></h3>
                        <p>Badges Earned</p>
                    </div>
                </div>
            </div>

            <div class="goal-card">
                <div class="goal-card-header">
                    <div>
                        <p class="goal-eyebrow"><?php echo htmlspecialchars($monthlyStats['month_label']); ?> Goal</p>
                        <h2><?php echo $monthlyStats['completed']; ?> / <?php echo $monthlyStats['goal']; ?> classes</h2>
                    </div>
                    <span class="goal-pill <?php echo $monthlyStats['goal_met'] ? 'is-complete' : ''; ?>">
                        <?php echo $monthlyStats['goal_met'] ? 'Goal Met' : $monthlyStats['remaining'] . ' left'; ?>
                    </span>
                </div>
                <div class="goal-progress" aria-hidden="true"><span style="width: <?php echo $monthlyStats['percent']; ?>%"></span></div>
                <p class="goal-caption">
                    <?php if ($monthlyStats['goal_met']): ?>
                        Strong month. You already cleared your attendance target.
                    <?php else: ?>
                        Keep the rhythm going. Every completed class moves the bar.
                    <?php endif; ?>
                </p>
                <form method="POST" class="goal-form">
                    <label for="monthly_attendance_goal">Set monthly target</label>
                    <div class="goal-form-row">
                        <input type="number" id="monthly_attendance_goal" name="monthly_attendance_goal" min="1" max="31" value="<?php echo $monthlyStats['goal']; ?>" required>
                        <button type="submit" name="update_goal" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>

            <div class="badge-summary-card">
                <div class="badge-summary-header">
                    <h2><i class="fas fa-award"></i> Achievement Wall</h2>
                    <span><?php echo $badgeProgress['unlocked_count']; ?> / <?php echo $badgeProgress['total_count']; ?> unlocked</span>
                </div>
                <div class="mini-badges">
                    <?php foreach ($badges as $badge): ?>
                        <?php $theme = $badgeThemes[$badge['key']] ?? ['emoji' => '✨', 'tone' => 'mint', 'tag' => 'Badge']; ?>
                        <div class="mini-badge tone-<?php echo htmlspecialchars($theme['tone']); ?> <?php echo $badge['unlocked'] ? 'is-unlocked' : ''; ?>">
                            <div class="mini-badge-pixel-corner"></div>
                            <div class="mini-badge-sticker"><?php echo htmlspecialchars($theme['emoji']); ?></div>
                            <div>
                                <strong><?php echo htmlspecialchars($badge['label']); ?></strong>
                                <span class="mini-badge-tag"><?php echo htmlspecialchars($theme['tag']); ?></span>
                                <span class="mini-badge-ribbon"><?php echo htmlspecialchars($theme['ribbon']); ?></span>
                                <p><?php echo htmlspecialchars($badge['progress_text']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="right-panel">
            <div class="panel-section">
                <h2><i class="fas fa-sun"></i> Today's Classes</h2>
                <?php foreach ($todayClasses as $c): ?>
                    <div class="upcoming-item">
                        <h3><?php echo htmlspecialchars($c['Title']); ?></h3>
                        <p><?php echo htmlspecialchars($c['Facility_Name']); ?> | <?php echo $c['formatted_time']; ?></p>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($todayClasses)) echo "<p class='no-data'>No classes today.</p>"; ?>
            </div>

            <div class="panel-section">
                <h2><i class="fas fa-calendar-check"></i> Upcoming Classes</h2>
                <?php foreach ($futureClasses as $c): ?>
                    <div class="upcoming-item">
                        <h3><?php echo htmlspecialchars($c['Title']); ?></h3>
                        <p><?php echo $c['formatted_date']; ?> at <?php echo $c['formatted_time']; ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Class History Section -->
            <div class="panel-section history-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2><i class="fas fa-history"></i> Class History</h2>
                    <a href="view_history.php" style="font-size: 0.8rem; color: var(--accent-blue); text-decoration: none;">View All</a>
                </div>
                <div class="history-scroll">
                    <?php if (empty($allHistory)): ?>
                        <p class="no-data">No class history yet.</p>
                    <?php else: ?>
                        <?php foreach ($allHistory as $h): ?>
                            <div class="history-item">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                                    <div>
                                        <h3><?php echo htmlspecialchars($h['Class_Title']); ?></h3>
                                        <p>
                                            <?php echo htmlspecialchars($h['Facility_Name']); ?> • <?php echo $h['formatted_date']; ?>
                                        </p>
                                    </div>
                                </div>

                                <div>
                                    <?php if ($h['Rating']): ?>
                                        <div class="rating-stars">
                                            <?php for($i=0; $i<$h['Rating']; $i++) echo '<i class="fas fa-star"></i>'; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="rate-dashboard-form">
                                        <input type="hidden" name="class_id" value="<?php echo $h['ClassID']; ?>">
                                        <select name="rating" class="rate-select" required>
                                            <option value="">Rate...</option>
                                            <option value="5" <?php echo ($h['Rating'] == 5) ? 'selected' : ''; ?>>5 - Excellent</option>
                                            <option value="4" <?php echo ($h['Rating'] == 4) ? 'selected' : ''; ?>>4 - Very Good</option>
                                            <option value="3" <?php echo ($h['Rating'] == 3) ? 'selected' : ''; ?>>3 - Good</option>
                                            <option value="2" <?php echo ($h['Rating'] == 2) ? 'selected' : ''; ?>>2 - Fair</option>
                                            <option value="1" <?php echo ($h['Rating'] == 1) ? 'selected' : ''; ?>>1 - Poor</option>
                                        </select>
                                        <button type="submit" name="rate_class_dashboard" class="rate-btn">
                                            <?php echo $h['Rating'] ? 'Update' : 'Submit'; ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="panel-section achievements-panel">
                <div class="achievement-header">
                    <h2><i class="fas fa-medal"></i> Badges & Milestones</h2>
                    <p>Progress markers that react to how often you show up.</p>
                </div>
                <div class="achievement-grid">
                    <?php foreach ($badges as $badge): ?>
                        <?php $theme = $badgeThemes[$badge['key']] ?? ['emoji' => '✨', 'tone' => 'mint', 'tag' => 'Badge']; ?>
                        <article class="achievement-card tone-<?php echo htmlspecialchars($theme['tone']); ?> <?php echo $badge['unlocked'] ? 'is-unlocked' : 'is-locked'; ?>">
                            <div class="achievement-pixel-frame"></div>
                            <div class="achievement-sparkle"><?php echo $badge['unlocked'] ? '✨' : '💭'; ?></div>
                            <div class="achievement-heart"><?php echo htmlspecialchars($theme['spark']); ?></div>
                            <div class="achievement-icon-wrap">
                                <div class="achievement-mascot"><?php echo htmlspecialchars($theme['mascot']); ?></div>
                                <div class="achievement-icon-badge"><?php echo htmlspecialchars($theme['emoji']); ?></div>
                                <div class="achievement-icon">
                                    <i class="fas <?php echo htmlspecialchars($badge['icon']); ?>"></i>
                                </div>
                            </div>
                            <div class="achievement-copy">
                                <div class="achievement-topline">
                                    <span class="achievement-tag"><?php echo htmlspecialchars($theme['tag']); ?></span>
                                    <span class="achievement-state <?php echo $badge['unlocked'] ? 'is-unlocked' : 'is-locked'; ?>">
                                        <?php echo $badge['unlocked'] ? 'Unlocked' : 'In Progress'; ?>
                                    </span>
                                </div>
                                <div class="achievement-ribbon"><?php echo htmlspecialchars($theme['ribbon']); ?></div>
                                <h3><?php echo htmlspecialchars($badge['label']); ?></h3>
                                <p><?php echo htmlspecialchars($badge['description']); ?></p>
                                <div class="achievement-footer">
                                    <div class="achievement-sport-icons" aria-hidden="true">
                                        <span>🏃</span>
                                        <span>💪</span>
                                        <span>🎀</span>
                                    </div>
                                    <span class="achievement-progress-text"><?php echo htmlspecialchars($badge['progress_text']); ?></span>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Simple banner logic
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('status')) {
            const banner = document.getElementById('statusBanner');
            const status = urlParams.get('status');
            
            if (status === 'profile_updated') {
                banner.textContent = "Profile Updated Successfully";
                banner.className = "status-banner is-visible is-success";
            } else if (status === 'profile_photo_failed') {
                banner.textContent = "Profile saved, but the photo upload failed. Try a PNG, JPG, GIF, or WebP image.";
                banner.className = "status-banner is-visible is-error";
            } else if (status === 'goal_updated') {
                banner.textContent = "Monthly attendance goal updated.";
                banner.className = "status-banner is-visible is-success";
            } else if (status === 'rated') {
                banner.textContent = "Rating submitted successfully!";
                banner.className = "status-banner is-visible is-success";
            }
            
            setTimeout(() => banner.classList.remove('is-visible'), 3000);
        }

        const photoInput = document.getElementById('profile_photo');
        const photoFileName = document.getElementById('photoFileName');
        const photoPreview = document.getElementById('profileAvatarPreview');
        const photoFallback = document.getElementById('profileAvatarFallback');

        if (photoInput) {
            photoInput.addEventListener('change', () => {
                const file = photoInput.files && photoInput.files[0];
                if (!file) {
                    if (photoFileName) {
                        photoFileName.textContent = 'PNG, JPG, GIF, or WebP';
                    }
                    return;
                }

                if (photoFileName) {
                    photoFileName.textContent = file.name;
                }

                if (!file.type.startsWith('image/') || !photoPreview) {
                    return;
                }

                const objectUrl = URL.createObjectURL(file);
                photoPreview.src = objectUrl;
                photoPreview.classList.remove('is-hidden');
                if (photoFallback) {
                    photoFallback.classList.add('is-hidden');
                }
                photoPreview.onload = () => URL.revokeObjectURL(objectUrl);
            });
        }
    </script>
</body>
</html>
