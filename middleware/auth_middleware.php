<?php
// middleware/auth_middleware.php
function checkAuth() {
    require_once '../config/database.php';
    require_once '../classes/Auth.php';
    
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    
    $auth->requireLogin();
    return $auth;
}

function checkAdminAuth() {
    require_once '../config/database.php';
    require_once '../classes/Auth.php';
    
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    
    $auth->requireAdmin();
    return $auth;
}
?>