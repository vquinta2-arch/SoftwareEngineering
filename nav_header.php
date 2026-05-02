<?php
/**
 * nav_header.php - Shared top navigation bar
 * Include at the top of <body> on every page.
 * Detects login state and role to show appropriate links.
 */

require_once 'session_congif.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/auth.php';

$_navUserId  = $_SESSION['user_id'] ?? null;
$_navIsAdmin = $_navUserId ? is_admin_user((int)$_navUserId)  : false;
$_navIsStaff = $_navUserId ? is_staff_member((int)$_navUserId) : false;
$_navCurrent = basename($_SERVER['PHP_SELF']);

function _nav_active(string $page, string $current): string {
    return $current === $page ? ' class="nav-active"' : '';
}
?>
<style>
    /* ── FitAustin shared nav ─────────────────────────────────────────── */
    nav.fa-topnav {
        position: sticky;
        top: 0;
        z-index: 2000;
        width: 100%;
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0 48px;
        height: 64px;
        background: rgba(10, 14, 39, 0.88);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        box-sizing: border-box;
    }

    nav.fa-topnav .fa-nav-logo {
        font-size: 1.4rem;
        font-weight: 800;
        background: linear-gradient(135deg, #60a5fa, #a78bfa);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
        letter-spacing: -0.5px;
        text-decoration: none;
        white-space: nowrap;
        flex-shrink: 0;
    }

    nav.fa-topnav .fa-nav-links {
        display: flex;
        align-items: center;
        gap: 28px;
        list-style: none;
        margin: 0;
        padding: 0;
        flex-wrap: nowrap;
    }

    nav.fa-topnav .fa-nav-links a {
        text-decoration: none;
        color: rgba(255, 255, 255, 0.85);
        font-size: 0.92rem;
        font-weight: 500;
        transition: color 0.2s;
        white-space: nowrap;
        position: relative;
    }

    nav.fa-topnav .fa-nav-links a::after {
        content: '';
        position: absolute;
        bottom: -4px;
        left: 0;
        width: 0;
        height: 2px;
        background: linear-gradient(90deg, #60a5fa, #a78bfa);
        transition: width 0.25s ease;
    }

    nav.fa-topnav .fa-nav-links a:hover,
    nav.fa-topnav .fa-nav-links a.nav-active {
        color: #a78bfa;
    }

    nav.fa-topnav .fa-nav-links a:hover::after,
    nav.fa-topnav .fa-nav-links a.nav-active::after {
        width: 100%;
    }

    /* Staff/Admin highlighted links */
    nav.fa-topnav .fa-nav-links a.fa-staff-link {
        color: #4ade80;
    }
    nav.fa-topnav .fa-nav-links a.fa-admin-link {
        color: #fb923c;
    }
    nav.fa-topnav .fa-nav-links a.fa-staff-link:hover,
    nav.fa-topnav .fa-nav-links a.fa-admin-link:hover {
        color: #ffffff;
    }

    nav.fa-topnav .fa-nav-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
    }

    nav.fa-topnav .fa-nav-btn {
        padding: 8px 20px;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        white-space: nowrap;
        transition: all 0.25s;
        border: 1px solid rgba(255, 255, 255, 0.2);
        background: rgba(255, 255, 255, 0.08);
        color: #ffffff;
        font-family: inherit;
        display: inline-block;
        line-height: normal;
    }

    nav.fa-topnav .fa-nav-btn:hover {
        background: rgba(255, 255, 255, 0.18);
        transform: translateY(-1px);
    }

    nav.fa-topnav .fa-nav-btn.fa-btn-signout {
        background: rgba(239, 68, 68, 0.12);
        border-color: rgba(239, 68, 68, 0.35);
        color: #fca5a5;
    }

    nav.fa-topnav .fa-nav-btn.fa-btn-signout:hover {
        background: rgba(239, 68, 68, 0.25);
        color: #ffffff;
    }

    /* Hide the sign-out form's default spacing */
    nav.fa-topnav form.fa-signout-form {
        margin: 0; padding: 0; display: inline;
    }

    @media (max-width: 860px) {
        nav.fa-topnav { padding: 0 20px; gap: 12px; }
        nav.fa-topnav .fa-nav-links { gap: 16px; }
    }
    @media (max-width: 640px) {
        nav.fa-topnav .fa-nav-links { display: none; }
    }
    /* ── end shared nav ───────────────────────────────────────────────── */
</style>

<nav class="fa-topnav">
    <!-- Logo -->
    <a href="home_page.php" class="fa-nav-logo">FitAustin</a>

    <!-- Center links -->
    <ul class="fa-nav-links">
        <li><a href="home_page.php"<?php echo _nav_active('home_page.php', $_navCurrent); ?>>Home</a></li>
        <li><a href="inventory_page.php"<?php echo _nav_active('inventory_page.php', $_navCurrent); ?>>Classes</a></li>

        <?php if ($_navUserId): ?>
            <li><a href="calendar_view.php"<?php echo _nav_active('calendar_view.php', $_navCurrent); ?>>Calendar</a></li>
            <li><a href="profile_dual.php"<?php echo _nav_active('profile_dual.php', $_navCurrent); ?>>My Profile</a></li>
        <?php endif; ?>

        <?php if ($_navIsStaff && !$_navIsAdmin): ?>
            <li><a href="staff_dashboard.php" class="fa-staff-link"<?php echo _nav_active('staff_dashboard.php', $_navCurrent); ?>>Staff Dashboard</a></li>
        <?php endif; ?>

        <?php if ($_navIsAdmin): ?>
            <li><a href="staff_dashboard.php" class="fa-staff-link"<?php echo _nav_active('staff_dashboard.php', $_navCurrent); ?>>Staff Dashboard</a></li>
            <li><a href="admin_unified_portal.php" class="fa-admin-link"<?php echo _nav_active('admin_unified_portal.php', $_navCurrent); ?>>Admin Portal</a></li>
        <?php endif; ?>
    </ul>

    <!-- Right side: login or sign out -->
    <div class="fa-nav-right">
        <?php if ($_navUserId): ?>
            <form class="fa-signout-form" method="POST" action="logout.php">
                <button type="submit" class="fa-nav-btn fa-btn-signout">Sign Out</button>
            </form>
        <?php else: ?>
            <a href="login.php" class="fa-nav-btn">Login</a>
        <?php endif; ?>
    </div>
</nav>
