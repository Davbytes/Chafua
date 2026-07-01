<?php
// ajax/add_to_cart.php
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
if (!isset($input['meal_id']) || !is_numeric($input['meal_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid meal ID']);
    exit;
}

$meal_id = (int)$input['meal_id'];
$quantity = isset($input['quantity']) && is_numeric($input['quantity']) ? (int)$input['quantity'] : 1;

// Validate quantity
if ($quantity <= 0 || $quantity > 10) {
    echo json_encode(['success' => false, 'message' => 'Invalid quantity. Must be between 1 and 10']);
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
        echo json_encode(['success' => false, 'message' => 'Please login to add items to cart']);
        exit;
    }
    
    $current_user = $auth->getCurrentUser();
    $user_id = $current_user['id'];
    
    // Add item to cart
    $result = $cart->addItem($user_id, $meal_id, $quantity);
    
    if ($result['success']) {
        // Get updated cart count
        $cart_count = $cart->getCartCount($user_id);
        $cart_total = $cart->getCartTotal($user_id);
        
        echo json_encode([
            'success' => true,
            'message' => $result['message'],
            'cart_count' => $cart_count,
            'cart_total' => number_format($cart_total, 2)
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => $result['message']
        ]);
    }
    
} catch (Exception $e) {
    error_log("Add to cart error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while adding item to cart']);
}
?>