<?php
class Order {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Create order from cart
    public function createFromCart($user_id, $pickup_time, $payment_method = 'balance', $special_instructions = '') {
        try {
            $this->conn->beginTransaction();
            
            // Get cart items
            $cart_query = "SELECT ci.*, m.name, 
                                  COALESCE(ma.special_price, m.price) as price,
                                  COALESCE(ma.is_available, m.is_available) as is_available
                           FROM cart_items ci
                           JOIN meals m ON ci.meal_id = m.id
                           LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
                           WHERE ci.user_id = :user_id";
            
            $stmt = $this->conn->prepare($cart_query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            $cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (empty($cart_items)) {
                throw new Exception('Cart is empty');
            }
            
            // Check if all items are available
            foreach ($cart_items as $item) {
                if (!$item['is_available']) {
                    throw new Exception('Some items in your cart are no longer available');
                }
            }
            
            // Calculate total
            $total_amount = 0;
            foreach ($cart_items as $item) {
                $total_amount += $item['quantity'] * $item['price'];
            }
            
            // Check user balance if paying with balance
            if ($payment_method === 'balance') {
                $balance_query = "SELECT account_balance FROM users WHERE id = :user_id";
                $stmt = $this->conn->prepare($balance_query);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user['account_balance'] < $total_amount) {
                    throw new Exception('Insufficient account balance');
                }
            }
            
            // Generate order number
            $order_number = 'ORD' . date('Ymd') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            
            // Calculate estimated ready time (max prep time + buffer)
            $max_prep_time = 0;
            foreach ($cart_items as $item) {
                $prep_query = "SELECT prep_time_minutes FROM meals WHERE id = :meal_id";
                $stmt = $this->conn->prepare($prep_query);
                $stmt->bindParam(':meal_id', $item['meal_id']);
                $stmt->execute();
                $meal = $stmt->fetch(PDO::FETCH_ASSOC);
                $max_prep_time = max($max_prep_time, $meal['prep_time_minutes']);
            }
            $estimated_ready_time = date('Y-m-d H:i:s', strtotime("+{$max_prep_time} minutes"));
            
            // Create order
            $order_query = "INSERT INTO orders (user_id, order_number, total_amount, payment_method, 
                                              pickup_time, estimated_ready_time, special_instructions)
                           VALUES (:user_id, :order_number, :total_amount, :payment_method, 
                                  :pickup_time, :estimated_ready_time, :special_instructions)";
            
            $stmt = $this->conn->prepare($order_query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':order_number', $order_number);
            $stmt->bindParam(':total_amount', $total_amount);
            $stmt->bindParam(':payment_method', $payment_method);
            $stmt->bindParam(':pickup_time', $pickup_time);
            $stmt->bindParam(':estimated_ready_time', $estimated_ready_time);
            $stmt->bindParam(':special_instructions', $special_instructions);
            $stmt->execute();
            
            $order_id = $this->conn->lastInsertId();
            
            // Add order items
            foreach ($cart_items as $item) {
                $subtotal = $item['quantity'] * $item['price'];
                
                $item_query = "INSERT INTO order_items (order_id, meal_id, quantity, unit_price, subtotal)
                              VALUES (:order_id, :meal_id, :quantity, :unit_price, :subtotal)";
                
                $stmt = $this->conn->prepare($item_query);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->bindParam(':meal_id', $item['meal_id']);
                $stmt->bindParam(':quantity', $item['quantity']);
                $stmt->bindParam(':unit_price', $item['price']);
                $stmt->bindParam(':subtotal', $subtotal);
                $stmt->execute();
            }
            
            // Process payment based on method
            if ($payment_method === 'balance') {
                // Handle balance payment (existing logic)
                $new_balance = $user['account_balance'] - $total_amount;
                $balance_update = "UPDATE users SET account_balance = :balance WHERE id = :user_id";
                $stmt = $this->conn->prepare($balance_update);
                $stmt->bindParam(':balance', $new_balance);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->execute();
                
                // Update order payment status
                $payment_update = "UPDATE orders SET payment_status = 'paid', status = 'confirmed' WHERE id = :order_id";
                $stmt = $this->conn->prepare($payment_update);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                
                // Log transaction
                $transaction_query = "INSERT INTO payment_transactions (user_id, order_id, transaction_type, amount, payment_method, status)
                                     VALUES (:user_id, :order_id, 'payment', :amount, 'balance', 'completed')";
                $stmt = $this->conn->prepare($transaction_query);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->bindParam(':amount', $total_amount);
                $stmt->execute();
                
                $status = 'confirmed';
            } elseif ($payment_method === 'mpesa') {
                // For M-Pesa, keep order as pending payment
                $payment_update = "UPDATE orders SET payment_status = 'pending', status = 'pending_payment' WHERE id = :order_id";
                $stmt = $this->conn->prepare($payment_update);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                
                // Create pending payment transaction
                $transaction_query = "INSERT INTO payment_transactions (user_id, order_id, transaction_type, amount, payment_method, status)
                                     VALUES (:user_id, :order_id, 'payment', :amount, 'mpesa', 'pending')";
                $stmt = $this->conn->prepare($transaction_query);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->bindParam(':amount', $total_amount);
                $stmt->execute();
                
                $status = 'pending_payment';
            } else {
                // For other payment methods, keep as pending
                $status = 'pending';
            }
            
            // Clear cart
            $clear_cart = "DELETE FROM cart_items WHERE user_id = :user_id";
            $stmt = $this->conn->prepare($clear_cart);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            
            // Add status history
            $status_query = "INSERT INTO order_status_history (order_id, status) VALUES (:order_id, :status)";
            $stmt = $this->conn->prepare($status_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':status', $status);
            $stmt->execute();
            
            $this->conn->commit();
            
            // Prepare response based on payment method
            $response = [
                'success' => true, 
                'order_id' => $order_id, 
                'order_number' => $order_number,
                'total_amount' => $total_amount,
                'payment_method' => $payment_method
            ];
            
            if ($payment_method === 'mpesa') {
                $response['redirect_to_payment'] = true;
                $response['payment_url'] = 'payment.php?order_id=' . $order_id;
                $response['message'] = 'Order created successfully. Redirecting to payment...';
            } else {
                $response['message'] = 'Order placed successfully';
            }
            
            return $response;
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    // Get user orders
    public function getUserOrders($user_id, $limit = 20) {
        $query = "SELECT o.*, COUNT(oi.id) as item_count
                  FROM orders o
                  LEFT JOIN order_items oi ON o.id = oi.order_id
                  WHERE o.user_id = :user_id
                  GROUP BY o.id
                  ORDER BY o.created_at DESC
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get order details
    public function getOrderDetails($order_id, $user_id = null) {
        $query = "SELECT o.*, u.first_name, u.last_name, u.email
                  FROM orders o
                  JOIN users u ON o.user_id = u.id
                  WHERE o.id = :order_id";
        
        if ($user_id) {
            $query .= " AND o.user_id = :user_id";
        }
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':order_id', $order_id);
        if ($user_id) {
            $stmt->bindParam(':user_id', $user_id);
        }
        $stmt->execute();
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            // Get order items
            $items_query = "SELECT oi.*, m.name, m.description, m.image_url
                           FROM order_items oi
                           JOIN meals m ON oi.meal_id = m.id
                           WHERE oi.order_id = :order_id";
            
            $stmt = $this->conn->prepare($items_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            $order['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get status history
            $history_query = "SELECT osh.*, u.first_name, u.last_name
                             FROM order_status_history osh
                             LEFT JOIN users u ON osh.changed_by = u.id
                             WHERE osh.order_id = :order_id
                             ORDER BY osh.created_at ASC";
            
            $stmt = $this->conn->prepare($history_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            $order['status_history'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return $order;
    }
    
    // Update order status (admin)
    public function updateStatus($order_id, $new_status, $admin_id, $notes = '') {
        try {
            $this->conn->beginTransaction();
            
            // Update order status
            $update_query = "UPDATE orders SET status = :status WHERE id = :order_id";
            $stmt = $this->conn->prepare($update_query);
            $stmt->bindParam(':status', $new_status);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            
            // Add to status history
            $history_query = "INSERT INTO order_status_history (order_id, status, changed_by, notes)
                             VALUES (:order_id, :status, :changed_by, :notes)";
            $stmt = $this->conn->prepare($history_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':status', $new_status);
            $stmt->bindParam(':changed_by', $admin_id);
            $stmt->bindParam(':notes', $notes);
            $stmt->execute();
            
            // Create notification for user
            $order_query = "SELECT user_id, order_number FROM orders WHERE id = :order_id";
            $stmt = $this->conn->prepare($order_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($order) {
                $notification_title = "Order Status Updated";
                $notification_message = "Your order #{$order['order_number']} status has been updated to: " . ucfirst($new_status);
                
                $notification_query = "INSERT INTO notifications (user_id, title, message, type, related_order_id)
                                      VALUES (:user_id, :title, :message, 'order_update', :order_id)";
                $stmt = $this->conn->prepare($notification_query);
                $stmt->bindParam(':user_id', $order['user_id']);
                $stmt->bindParam(':title', $notification_title);
                $stmt->bindParam(':message', $notification_message);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
            }
            
            $this->conn->commit();
            return ['success' => true, 'message' => 'Order status updated successfully'];
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            return ['success' => false, 'message' => 'Failed to update order status'];
        }
    }
    
    // Method to update payment status (called from payment.php after successful M-Pesa payment)
    public function updatePaymentStatus($order_id, $payment_status, $transaction_id = null) {
        try {
            $this->conn->beginTransaction();
            
            // Update order payment status
            if ($payment_status === 'paid') {
                $update_query = "UPDATE orders SET payment_status = 'paid', status = 'confirmed' WHERE id = :order_id";
            } else {
                $update_query = "UPDATE orders SET payment_status = :payment_status WHERE id = :order_id";
            }
            
            $stmt = $this->conn->prepare($update_query);
            $stmt->bindParam(':payment_status', $payment_status);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            
            // Update payment transaction
            if ($transaction_id) {
                $transaction_update = "UPDATE payment_transactions 
                                      SET status = :status, transaction_id = :transaction_id, updated_at = NOW()
                                      WHERE order_id = :order_id AND payment_method = 'mpesa'";
                $stmt = $this->conn->prepare($transaction_update);
                $stmt->bindParam(':status', $payment_status === 'paid' ? 'completed' : $payment_status);
                $stmt->bindParam(':transaction_id', $transaction_id);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
            }
            
            // Add status history if payment is successful
            if ($payment_status === 'paid') {
                $status_query = "INSERT INTO order_status_history (order_id, status, notes)
                                VALUES (:order_id, 'confirmed', 'Payment completed via M-Pesa')";
                $stmt = $this->conn->prepare($status_query);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                
                // Create notification for user
                $order_query = "SELECT user_id, order_number FROM orders WHERE id = :order_id";
                $stmt = $this->conn->prepare($order_query);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                $order = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($order) {
                    $notification_title = "Payment Successful";
                    $notification_message = "Payment for order #{$order['order_number']} has been confirmed. Your order is now being prepared.";
                    
                    $notification_query = "INSERT INTO notifications (user_id, title, message, type, related_order_id)
                                          VALUES (:user_id, :title, :message, 'payment_success', :order_id)";
                    $stmt = $this->conn->prepare($notification_query);
                    $stmt->bindParam(':user_id', $order['user_id']);
                    $stmt->bindParam(':title', $notification_title);
                    $stmt->bindParam(':message', $notification_message);
                    $stmt->bindParam(':order_id', $order_id);
                    $stmt->execute();
                }
            }
            
            $this->conn->commit();
            return ['success' => true, 'message' => 'Payment status updated successfully'];
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            return ['success' => false, 'message' => 'Failed to update payment status'];
        }
    }
}
?>