<?php
// ajax/remove_cart_item.php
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

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Validate input
if (!isset($input['cart_item_id']) || !is_numeric($input['cart_item_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid cart item ID']);
    exit;
}

$cart_item_id = (int)$input['cart_item_id'];

try {
    // Initialize database and classes
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    $cart = new Cart($db);
    
    // Check if user is logged in
    if (!$auth->isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Please login to remove cart items']);
        exit;
    }
    
    $current_user = $auth->getCurrentUser();
    $user_id = $current_user['id'];
    
    // Remove item from cart
    $result = $cart->removeItem($user_id, $cart_item_id);
    
    if ($result) {
        // Get updated cart count and total
        $cart_count = $cart->getCartCount($user_id);
        $cart_total = $cart->getCartTotal($user_id);
        
        echo json_encode([
            'success' => true,
            'message' => 'Item removed from cart successfully',
            'cart_count' => $cart_count,
            'cart_total' => number_format($cart_total, 2)
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to remove item from cart'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Remove cart item error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while removing cart item']);
}
?>