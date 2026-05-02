<?php

require_once 'session_config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login() {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php'); // or login page
        exit;
    }
}

function require_user_ids() {
    require_login();
    
    // Load database credentials
    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        http_response_code(500);
        echo 'Database Configuration Error';
        exit;
    }
    
    // Connect to database
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    if ($conn->connect_error) {
        http_response_code(500);
        echo 'Database Connection Error';
        exit;
    }
    
    // Check if user is in admin table
    $userId = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT UserID FROM Admins WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isAdmin = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    if (!$isAdmin) {
        http_response_code(403);
        echo 'Admin Privileges Required';
        exit;
    }

}

/**
 * REQUIRE INSTRUCTOR - Authorization middleware
 * 
 * Purpose: Enforces that only instructors can access protected pages
 * Usage: Call require_instructor() at the top of instructor-only pages
 * 
 * Behavior:
 *   - Calls require_login() first to ensure user is authenticated
 *   - Checks if user has entry in Instructors table
 *   - Sends 403 Forbidden and exits if user is not an instructor
 * 
 * Example: staff_dashboard.php uses this to block non-instructors
 */
function require_instructor() {
    require_login();
    
    // Load database credentials
    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        http_response_code(500);
        echo 'Database Configuration Error';
        exit;
    }
    
    // Connect to database
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    if ($conn->connect_error) {
        http_response_code(500);
        echo 'Database Connection Error';
        exit;
    }
    
    // Check if user is in instructors table & active
    $userId = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT UserID FROM Instructors WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isInstructor = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    // Deny access if not an instructor
    if (!$isInstructor) {
        http_response_code(403);
        echo 'Instructor Privileges Required';
        exit;
    }
}

/**
 * IS INSTRUCTOR - Check helper function
 * 
 * Purpose: Determine if a user (or current user) has instructor status
 * Returns: boolean - true if user is an instructor, false otherwise
 * 
 * Usage: Can be used to conditionally show UI elements (e.g., "Staff Dashboard" link)
 *        Used in profile_dual.php to display instructor-only navigation
 * 
 * Parameters:
 *   @param int|null $userId UserID to check. If null, uses current session user
 * 
 * Example:
 *   if (is_instructor($_SESSION['user_id'])) {
 *       echo '<a href="staff_dashboard.php">Staff Dashboard</a>';
 *   }
 */
function is_instructor($userId = null) {
    if ($userId === null) {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $userId = (int)$_SESSION['user_id'];
    }
    
    // Load database credentials
    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        return false;
    }
    
    // Connect to database
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    if ($conn->connect_error) {
        return false;
    }
    
    // Query Instructors table for this user (must be active)
    $stmt = $conn->prepare("SELECT UserID FROM Instructors WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isInstructor = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    return $isInstructor;
}

/**
 * REQUIRE STAFF ACCESS - Authorization middleware for staff roles
 * 
 * Purpose: Enforces that only instructors, admins, or facility managers can access protected pages
 * Usage: Call require_staff_access() at the top of staff-only pages
 * 
 * Behavior:
 *   - Calls require_login() first to ensure user is authenticated
 *   - Checks if user has entry in Instructors, Admins, or FacilityManagers tables
 *   - Sends 403 Forbidden and exits if user is not in any staff role
 * 
 * Example: staff_dashboard.php uses this to allow instructors, admins, and facility managers
 */
function require_staff_access() {
    require_login();
    
    // Load database credentials
    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        http_response_code(500);
        echo 'Database Configuration Error';
        exit;
    }
    
    // Connect to database
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    if ($conn->connect_error) {
        http_response_code(500);
        echo 'Database Connection Error';
        exit;
    }
    
    $userId = (int)$_SESSION['user_id'];
    
    // Check if user is in instructors table (active)
    $stmt = $conn->prepare("SELECT UserID FROM Instructors WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isInstructor = $result->num_rows > 0;
    
    // Check if user is in admins table (active)
    $stmt = $conn->prepare("SELECT UserID FROM Admins WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isAdmin = $result->num_rows > 0;
    
    // Check if user is in facility managers table (active)
    $stmt = $conn->prepare("SELECT UserID FROM FacilityManagers WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isFacilityManager = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    // Deny access if not in any staff role
    if (!$isInstructor && !$isAdmin && !$isFacilityManager) {
        http_response_code(403);
        echo 'Staff Access Required';
        exit;
    }
}

/**
 * IS STAFF MEMBER - Check helper function for staff roles
 * 
 * Purpose: Determine if a user (or current user) has any staff role (instructor, admin, facility manager)
 * Returns: boolean - true if user is in any staff role, false otherwise
 * 
 * Usage: Can be used to conditionally show UI elements (e.g., "Staff Dashboard" link)
 *        Used in profile_dual.php to display staff-only navigation
 * 
 * Parameters:
 *   @param int|null $userId UserID to check. If null, uses current session user
 * 
 * Example:
 *   if (is_staff_member($_SESSION['user_id'])) {
 *       echo '<a href="staff_dashboard.php">Staff Dashboard</a>';
 *   }
 */
function is_staff_member($userId = null) {
    if ($userId === null) {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $userId = (int)$_SESSION['user_id'];
    }
    
    // Load database credentials
    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        return false;
    }
    
    // Connect to database
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    if ($conn->connect_error) {
        return false;
    }
    
    // Check all three staff tables (must be active)
    $stmt = $conn->prepare("SELECT UserID FROM Instructors WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isInstructor = $result->num_rows > 0;
    
    $stmt = $conn->prepare("SELECT UserID FROM Admins WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isAdmin = $result->num_rows > 0;
    
    $stmt = $conn->prepare("SELECT UserID FROM FacilityManagers WHERE UserID = ? AND Status = 'active' LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isFacilityManager = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    return $isInstructor || $isAdmin || $isFacilityManager;
}

/**
 * IS ADMIN USER - Check helper function for admin role
 *
 * Purpose: Determine if a user (or current user) is in Admins table
 * Returns: boolean - true if user is an admin, false otherwise
 */
function is_admin_user($userId = null) {
    if ($userId === null) {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $userId = (int)$_SESSION['user_id'];
    }

    $env = parse_ini_file(dirname(__DIR__, 2) . '/.env');
    if (!$env) {
        return false;
    }

    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    if ($conn->connect_error) {
        return false;
    }

    // UI helper for admin-only links/pages; checks membership in Admins table.
    $stmt = $conn->prepare("SELECT UserID FROM Admins WHERE UserID = ? LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isAdmin = $result->num_rows > 0;

    $stmt->close();
    $conn->close();

    return $isAdmin;
}

// // Check that the logged-in user owns a resource (uses PDO)
// function require_owner(PDO $pdo, string $table, string $id_field, $id) {
//     require_login();
//     $stmt = $pdo->prepare("SELECT user_id FROM {$table} WHERE {$id_field} = :id LIMIT 1");
//     $stmt->execute([':id' => $id]);
//     $owner = $stmt->fetchColumn();
//     if (!$owner || (int)$owner !== (int)$_SESSION['user_id']) {
//         http_response_code(403);
//         echo 'Forbidden';
//         exit;
//     }
// }
