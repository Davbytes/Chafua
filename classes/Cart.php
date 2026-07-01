<?php
class Cart {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Add item to cart
    public function addItem($user_id, $meal_id, $quantity = 1) {
        // Check if meal is available
        $meal_query = "SELECT m.*, COALESCE(ma.is_available, m.is_available) as final_availability,
                              COALESCE(ma.special_price, m.price) as final_price
                       FROM meals m 
                       LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
                       WHERE m.id = :meal_id AND m.is_available = 1";
        
        $stmt = $this->conn->prepare($meal_query);
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->execute();
        $meal = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$meal || !$meal['final_availability']) {
            return ['success' => false, 'message' => 'Meal is not available'];
        }
        
        // Check if item already exists in cart
        $check_query = "SELECT id, quantity FROM cart_items WHERE user_id = :user_id AND meal_id = :meal_id";
        $stmt = $this->conn->prepare($check_query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            // Update existing item
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            $new_quantity = $existing['quantity'] + $quantity;
            
            $update_query = "UPDATE cart_items SET quantity = :quantity WHERE id = :id";
            $stmt = $this->conn->prepare($update_query);
            $stmt->bindParam(':quantity', $new_quantity);
            $stmt->bindParam(':id', $existing['id']);
            $result = $stmt->execute();
        } else {
            // Add new item
            $insert_query = "INSERT INTO cart_items (user_id, meal_id, quantity) VALUES (:user_id, :meal_id, :quantity)";
            $stmt = $this->conn->prepare($insert_query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':meal_id', $meal_id);
            $stmt->bindParam(':quantity', $quantity);
            $result = $stmt->execute();
        }
        
        return $result ? 
            ['success' => true, 'message' => 'Item added to cart'] : 
            ['success' => false, 'message' => 'Failed to add item to cart'];
    }
    
    // Get cart items for user
    public function getCartItems($user_id) {
        $query = "SELECT ci.*, m.name, m.description, m.image_url,
                         COALESCE(ma.special_price, m.price) as price,
                         COALESCE(ma.is_available, m.is_available) as is_available,
                         (ci.quantity * COALESCE(ma.special_price, m.price)) as subtotal
                  FROM cart_items ci
                  JOIN meals m ON ci.meal_id = m.id
                  LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
                  WHERE ci.user_id = :user_id
                  ORDER BY ci.added_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Update cart item quantity
    public function updateQuantity($user_id, $cart_item_id, $quantity) {
        if ($quantity <= 0) {
            return $this->removeItem($user_id, $cart_item_id);
        }
        
        $query = "UPDATE cart_items SET quantity = :quantity 
                  WHERE id = :cart_item_id AND user_id = :user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':quantity', $quantity);
        $stmt->bindParam(':cart_item_id', $cart_item_id);
        $stmt->bindParam(':user_id', $user_id);
        
        return $stmt->execute();
    }
    
    // Remove item from cart
    public function removeItem($user_id, $cart_item_id) {
        $query = "DELETE FROM cart_items WHERE id = :cart_item_id AND user_id = :user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':cart_item_id', $cart_item_id);
        $stmt->bindParam(':user_id', $user_id);
        return $stmt->execute();
    }
    
    // Clear entire cart
    public function clearCart($user_id) {
        $query = "DELETE FROM cart_items WHERE user_id = :user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        return $stmt->execute();
    }
    
    // Get cart total
    public function getCartTotal($user_id) {
        $query = "SELECT SUM(ci.quantity * COALESCE(ma.special_price, m.price)) as total
                  FROM cart_items ci
                  JOIN meals m ON ci.meal_id = m.id
                  LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
                  WHERE ci.user_id = :user_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['total'] ?: 0;
    }
    
    // Get cart item count
    public function getCartCount($user_id) {
        $query = "SELECT SUM(quantity) as count FROM cart_items WHERE user_id = :user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['count'] ?: 0;
    }
}?>