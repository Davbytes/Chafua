<?php
// ajax/clear_cart.php
require_once '../config/database.php';
require_once '../classes/Auth.php';
require_once '../classes/Cart.php';

// Set JSON response header
header('Content-Type: application/json');

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    // Initialize database and classes
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    $cart = new Cart($db);
    
    // Check if user is logged in
    if (!$auth->isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Please login to clear cart']);
        exit;
    }
    
    $current_user = $auth->getCurrentUser();
    $user_id = $current_user['id'];
    
    // Clear entire cart
    $result = $cart->clearCart($user_id);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'message' => 'Cart cleared successfully',
            'cart_count' => 0,
            'cart_total' => '0.00'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to clear cart'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Clear cart error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while clearing cart']);
}
?>