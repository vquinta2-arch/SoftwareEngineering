<?php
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
    $stmt = $conn->prepare("SELECT UserID FROM Admins WHERE UserID = ? LIMIT 1");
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
    
    // Check if user is in instructors table
    $userId = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT UserID FROM Instructors WHERE UserID = ? LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isInstructor = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    if (!$isInstructor) {
        http_response_code(403);
        echo 'Instructor Privileges Required';
        exit;
    }
}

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
    
    $stmt = $conn->prepare("SELECT UserID FROM Instructors WHERE UserID = ? LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isInstructor = $result->num_rows > 0;
    
    $stmt->close();
    $conn->close();
    
    return $isInstructor;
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
