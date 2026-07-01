<?php
// ajax/update_cart_item.php
require_once '../config/database.php';
require_once '../classes/Auth.php';
require_once '../classes/Cart.php';

header('Content-Type: application/json');

try {
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    $cart = new Cart($db);

    // Check if user is logged in
    if (!$auth->isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Please log in to continue']);
        exit;
    }

    $current_user = $auth->getCurrentUser();
    $user_id = $current_user['id'];

    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    $cart_item_id = $input['cart_item_id'] ?? 0;
    $quantity = $input['quantity'] ?? 0;

    // Validate input
    if ($cart_item_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid cart item']);
        exit;
    }

    if ($quantity < 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid quantity']);
        exit;
    }

    // Update cart item quantity
    $result = $cart->updateQuantity($user_id, $cart_item_id, $quantity);

    if ($result) {
        echo json_encode([
            'success' => true, 
            'message' => $quantity > 0 ? 'Quantity updated successfully' : 'Item removed from cart'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update cart item']);
    }

} catch (Exception $e) {
    error_log('Update cart item error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred']);
}
?>