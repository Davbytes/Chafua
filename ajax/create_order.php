<?php
// ajax/create_order.php
require_once '../config/database.php';
require_once '../classes/Auth.php';
require_once '../classes/Cart.php';

header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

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

    // Get cart items and total
    $cart_items = $cart->getCartItems($user_id);
    if (empty($cart_items)) {
        echo json_encode(['success' => false, 'message' => 'Your cart is empty']);
        exit;
    }

    // Filter out unavailable items and recalculate total
    $available_items = [];
    $total_amount = 0;
    
    foreach ($cart_items as $item) {
        if ($item['is_available']) {
            $available_items[] = $item;
            $total_amount += $item['subtotal'];
        }
    }

    if (empty($available_items)) {
        echo json_encode(['success' => false, 'message' => 'All items in your cart are currently unavailable']);
        exit;
    }

    if ($total_amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid order total']);
        exit;
    }

    // Generate unique order number
    $order_number = 'ORD' . date('YmdHis') . str_pad($user_id, 4, '0', STR_PAD_LEFT);

    // Start transaction
    $db->beginTransaction();

    try {
        // Create order record
        $order_query = "INSERT INTO orders (order_number, user_id, total_amount, status, payment_status, created_at) 
                        VALUES (:order_number, :user_id, :total_amount, 'pending', 'pending', NOW())";
        
        $stmt = $db->prepare($order_query);
        $stmt->bindParam(':order_number', $order_number);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':total_amount', $total_amount);
        $stmt->execute();
        
        $order_id = $db->lastInsertId();

        // Create order items (only for available items)
        foreach ($available_items as $item) {
            $order_item_query = "INSERT INTO order_items (order_id, meal_id, quantity, unit_price, subtotal, meal_name) 
                                VALUES (:order_id, :meal_id, :quantity, :unit_price, :subtotal, :meal_name,)";
            
            $stmt = $db->prepare($order_item_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':meal_id', $item['meal_id']);
            $stmt->bindParam(':quantity', $item['quantity']);
            $stmt->bindParam(':unit_price', $item['price']);
            $stmt->bindParam(':subtotal', $item['subtotal']);
            $stmt->bindParam(':meal_name', $item['name']);
            //$stmt->bindParam(':meal_description', $item['description']);
            $stmt->execute();
        }

        // Add order status history
        $history_query = "INSERT INTO order_status_history (order_id, status, notes, created_at) 
                         VALUES (:order_id, 'pending', 'Order created and awaiting payment', NOW())";
        $stmt = $db->prepare($history_query);
        $stmt->bindParam(':order_id', $order_id);
        $stmt->execute();

        // Clear cart after successful order creation
        $cart->clearCart($user_id);

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Order created successfully',
            'order_id' => $order_id,
            'order_number' => $order_number,
            'total_amount' => $total_amount,
            'items_count' => count($available_items)
        ]);

    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }

} catch (Exception $e) {
    error_log('Order creation error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Order creation failed: ' . $e->getMessage()
    ]);
}
?>