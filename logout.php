<?php
session_start();

// Unset all session variables
$_SESSION = array();

// Delete the session cookie if it exists
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Optional: Clear any remember-me cookies
// setcookie('remember_me', '', time() - 3600, '/');

// Redirect to login page or home page
header("Location: login.php");
exit();
?>