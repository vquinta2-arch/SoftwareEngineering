<?php
session_start();

function require_login() {
    if (empty($_SESSION['user_id'])) {
        header('Location: registration.html'); // or login page
        exit;
    }
}

function require_user_ids(array $allowed_ids) {
    require_login();
    if (!in_array((int)$_SESSION['user_id'], $allowed_ids, true)) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    else {
        header('Location: view_all_reservations.html'); // redirect to reservations page
        exit;
        // Optional: You can log unauthorized access attempts here
    }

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