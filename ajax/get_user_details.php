<?php
// admin/get_user_details.php
require_once '../middleware/auth_middleware.php';
require_once '../classes/Users.php';

// Check admin authentication
$auth = checkAdminAuth();

// Set JSON header
header('Content-Type: application/json');

try {
    // Get user ID from request
    $user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if (!$user_id) {
        throw new Exception('Invalid user ID');
    }
    
    // Initialize database and Users class
    $database = new Database();
    $db = $database->getConnection();
    $users = new Users($db);
    
    // Get user details
    $user = $users->getUserDetails($user_id);
    
    if (!$user) {
        throw new Exception('User not found');
    }
    
    // Return success response
    echo json_encode([
        'success' => true,
        'user' => $user
    ]);
    
} catch (Exception $e) {
    // Return error response
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>