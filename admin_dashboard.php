<?php
/**
 * ADMIN DASHBOARD
 * * Access: Only Admins (verified via require_user_ids() or similar)
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
include 'auth.php';

// 1. STRICT ADMIN AUTHENTICATION
// Assuming require_user_ids() is your admin-only gate
require_user_ids(); 

$userId = (int) $_SESSION['user_id'];
$env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
$conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);

// 2. FETCH ADMIN USER INFO
$userStmt = $conn->prepare("SELECT First_Name, Last_Name, Email, Profile_Photo_Path FROM Users WHERE UserID = ?");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$initials = strtoupper(substr($user['First_Name'] ?? 'A', 0, 1) . substr($user['Last_Name'] ?? '', 0, 1));

// 3. SYSTEM STATISTICS (Admin Level)
// Total Active Users
$statsQuery = $conn->query("SELECT 
    (SELECT COUNT(*) FROM Users WHERE Status = 'active') as TotalUsers,
    (SELECT COUNT(*) FROM Classes WHERE Status = 'active') as ActiveClasses,
    (SELECT COUNT(*) FROM Reservations WHERE Status = 'active') as ActiveReservations,
    (SELECT COUNT(*) FROM Facilities WHERE Status = 'active') as FacilitiesCount");
$stats = $statsQuery->fetch_assoc();

// 4. RECENT SYSTEM ACTIVITY (Last 5 Overrides)
// We join with Users to show the Name of the Admin who did the override
$activityQuery = $conn->query("
    (SELECT 
        'Class' as Type, 
        Title as Name, 
        Cancelled_At, 
        Cancel_Reason,
        u.First_Name as AdminName
    FROM Classes c
    LEFT JOIN Users u ON c.Cancelled_By_UserID = u.UserID
    WHERE c.Status = 'deactivated')
    
    UNION ALL
    
    (SELECT 
        'Reservation' as Type, 
        CONCAT('User ID: ', r.UserID) as Name, 
        Cancelled_At, 
        Cancel_Reason,
        u.First_Name as AdminName
    FROM Reservations r
    LEFT JOIN Users u ON r.Cancelled_By_UserID = u.UserID
    WHERE r.Status = 'deactivated')
    
    ORDER BY Cancelled_At DESC 
    LIMIT 5");
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="staff_dashboard.css">
    <style>
        :root { --admin-accent: #f59e0b; }
        .admin-badge { background: var(--admin-accent); color: black; padding: 2px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: bold; margin-left: 10px; vertical-align: middle; }
        .btn-admin { background: #dc2626 !important; color: white !important; } /* Red for "Dangerous" Admin actions */
        .activity-item { padding: 15px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .activity-type { font-size: 0.7rem; text-transform: uppercase; color: var(--admin-accent); }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <div class="left-panel">
            <div class="profile-card">
                <div class="profile-avatar-wrap">
                    <?php if (!empty($user['Profile_Photo_Path'])): ?>
                        <img src="<?php echo htmlspecialchars($user['Profile_Photo_Path']); ?>" class="profile-avatar">
                    <?php else: ?>
                        <div class="profile-avatar-fallback"><?php echo $initials; ?></div>
                    <?php endif; ?>
                </div>
                <h1>Admin: <?php echo htmlspecialchars($user['First_Name']); ?><span class="admin-badge">SYSTEM</span></h1>
                <p><?php echo htmlspecialchars($user['Email']); ?></p>

                <div class="profile-actions">
                    <a href="admin_delete_assets.php" class="btn btn-admin">
                        <i class="fas fa-exclamation-triangle"></i> System Overrides
                    </a>
                    <a href="view_all_users.php" class="btn btn-primary">
                        <i class="fas fa-users-cog"></i> User Management
                    </a>
                    <a href="inventory_page.php" class="btn btn-primary">
                        <i class="fas fa-eye"></i> View Live Site
                    </a>
                    <form method="POST" action="logout.php" style="margin-top:10px;">
                        <button type="submit" class="btn btn-secondary" style="width:100%">
                            <i class="fas fa-sign-out-alt"></i> Log Out
                        </button>
                    </form>
                </div>
            </div>
          
            <div class="stats-card">
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-user-shield"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['TotalUsers']; ?></h3>
                        <p>Total Active Users</p>
                    </div>
                </div>
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-dumbbell"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['ActiveClasses']; ?></h3>
                        <p>Live Classes</p>
                    </div>
                </div>
                <div class="stat">
                    <div class="stat-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['FacilitiesCount']; ?></h3>
                        <p>Managed Facilities</p>
                    </div>
                </div>
            </div>
        </div>
      
        <div class="right-panel">
            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-history"></i>
                    <h2>Recent Administrative Actions</h2>
                </div>
                
                <div class="class-list">
                    <?php while($act = $activityQuery->fetch_assoc()): ?>
                        <div class="activity-item">
                            <span class="activity-type"><?php echo $act['Type']; ?> Deactivated</span>
                            <h3 style="margin: 5px 0;"><?php echo htmlspecialchars($act['Name']); ?></h3>
                            <p style="font-size: 0.85rem; color: #a6bdd4;">
                                <i class="fas fa-comment-alt"></i> Reason: "<?php echo htmlspecialchars($act['Cancel_Reason']); ?>"
                            </p>
                            <p style="font-size: 0.75rem; opacity: 0.7;">
                                <i class="far fa-clock"></i> <?php echo date('M d, Y g:i A', strtotime($act['Cancelled_At'])); ?>
                            </p>
                        </div>
                    <?php endwhile; ?>
                    
                    <?php if ($activityQuery->num_rows == 0): ?>
                        <div class="no-data"><p>No recent overrides recorded.</p></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="panel-section">
                <div class="section-header">
                    <i class="fas fa-tools"></i>
                    <h2>Quick Launch Tools</h2>
                </div>
                <div class="grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                    <div class="admin-card" style="background: rgba(255,255,255,0.05); padding: 20px; border-radius: 12px;">
                        <h4>Facility Audit</h4>
                        <p><small>View occupancy and maintenance status.</small></p>
                        <a href="#" class="btn btn-primary btn-sm">Open Audit</a>
                    </div>
                    <div class="admin-card" style="background: rgba(255,255,255,0.05); padding: 20px; border-radius: 12px;">
                        <h4>Instructor Payroll</h4>
                        <p><small>Summarize hours for current pay period.</small></p>
                        <a href="#" class="btn btn-primary btn-sm">View Payroll</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
