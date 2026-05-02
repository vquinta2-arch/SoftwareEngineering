<?php
// Configure for HTTP-only environment
session_set_cookie_params([
    'lifetime' => 0,           // Session ends when browser closes
    'path' => '/', 
    'domain' => '', 
    'secure' => false,         // MUST be false for an HTTP-only site, it the website were HTTPS, this can be true, because then it would enforce encryption
    'httponly' => true,        // STILL CRITICAL: Stops JavaScript theft (XSS)
    'samesite' => 'Lax'        // Best balance for HTTP samesite works as if the user is directly accessing the website, or if it went trought navigation. For instance, it prevents third party access
]);

session_start();

// Browser Fingerprinting
// Since the ID is easier to steal on HTTP, we check if the user's browser changes.
if (isset($_SESSION['user_agent'])) {
    if ($_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        // Someone likely stole the session ID and is using a different browser
        session_unset();
        session_destroy();
        exit("Security Violation: Session terminated.");
    }
} else {
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
}

// Prevent Session Fixation
if (!isset($_SESSION['initiated'])) {
    session_regenerate_id(true);
    $_SESSION['initiated'] = true;
}
?>
