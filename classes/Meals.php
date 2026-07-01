<?php
// classes/Meals.php - FIXED VERSION
class Meals {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Get all meals with optional filters
    public function getAllMeals($filters = []) {
        $query = "SELECT m.*, c.name as category_name 
                  FROM meals m 
                  LEFT JOIN categories c ON m.category_id = c.id 
                  WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['category_id'])) {
            $query .= " AND m.category_id = :category_id";
            $params[':category_id'] = $filters['category_id'];
        }
        
        if (!empty($filters['search'])) {
            $query .= " AND (m.name LIKE :search OR m.description LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        
        if (isset($filters['is_available'])) {
            $query .= " AND m.is_available = :is_available";
            $params[':is_available'] = $filters['is_available'];
        }
        
        $query .= " ORDER BY m.name ASC";
        
        $stmt = $this->conn->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get meal by ID
    public function getMealById($id) {
        $query = "SELECT m.*, c.name as category_name 
                  FROM meals m 
                  LEFT JOIN categories c ON m.category_id = c.id 
                  WHERE m.id = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Add new meal - FIXED TO MATCH DATABASE SCHEMA
    public function addMeal($data) {
        try {
            // Validate required fields
            if (empty($data['name']) || empty($data['price']) || empty($data['category_id'])) {
                error_log("Meal validation failed: Missing name, price, or category_id");
                return false;
            }
            
            // Set default values for optional fields (matching database columns)
            $data['description'] = $data['description'] ?? '';
            $data['image_url'] = $data['image_url'] ?? '';
            $data['is_vegetarian'] = isset($data['is_vegetarian']) ? (int)$data['is_vegetarian'] : 0;
            $data['is_vegan'] = isset($data['is_vegan']) ? (int)$data['is_vegan'] : 0;
            $data['allergens'] = $data['allergens'] ?? '';
            $data['calories'] = $data['calories'] ?? 0;
            $data['prep_time_minutes'] = $data['preparation_time'] ?? 15; // Map preparation_time to prep_time_minutes
            $data['is_available'] = isset($data['is_available']) ? (int)$data['is_available'] : 1;
            $data['daily_limit'] = $data['daily_limit'] ?? null;
            $data['current_stock'] = $data['current_stock'] ?? null;
            
            // Note: Removed 'ingredients' field as it doesn't exist in database
            $query = "INSERT INTO meals (name, description, price, category_id, image_url, 
                      is_vegetarian, is_vegan, allergens, calories, prep_time_minutes, 
                      is_available, daily_limit, current_stock) 
                      VALUES (:name, :description, :price, :category_id, :image_url, 
                      :is_vegetarian, :is_vegan, :allergens, :calories, :prep_time_minutes,
                      :is_available, :daily_limit, :current_stock)";
            
            $stmt = $this->conn->prepare($query);
            
            // Bind parameters with explicit types
            $stmt->bindParam(':name', $data['name'], PDO::PARAM_STR);
            $stmt->bindParam(':description', $data['description'], PDO::PARAM_STR);
            $stmt->bindParam(':price', $data['price'], PDO::PARAM_STR);
            $stmt->bindParam(':category_id', $data['category_id'], PDO::PARAM_INT);
            $stmt->bindParam(':image_url', $data['image_url'], PDO::PARAM_STR);
            $stmt->bindParam(':is_vegetarian', $data['is_vegetarian'], PDO::PARAM_INT);
            $stmt->bindParam(':is_vegan', $data['is_vegan'], PDO::PARAM_INT);
            $stmt->bindParam(':allergens', $data['allergens'], PDO::PARAM_STR);
            $stmt->bindParam(':calories', $data['calories'], PDO::PARAM_INT);
            $stmt->bindParam(':prep_time_minutes', $data['prep_time_minutes'], PDO::PARAM_INT);
            $stmt->bindParam(':is_available', $data['is_available'], PDO::PARAM_INT);
            $stmt->bindParam(':daily_limit', $data['daily_limit'], PDO::PARAM_INT);
            $stmt->bindParam(':current_stock', $data['current_stock'], PDO::PARAM_INT);
            
            $result = $stmt->execute();
            
            if (!$result) {
                error_log("Database error in addMeal: " . print_r($stmt->errorInfo(), true));
                return false;
            }
            
            return true;
            
        } catch (PDOException $e) {
            error_log("PDO Exception in addMeal: " . $e->getMessage());
            return false;
        } catch (Exception $e) {
            error_log("General Exception in addMeal: " . $e->getMessage());
            return false;
        }
    }
    
    // Update meal - FIXED TO MATCH DATABASE SCHEMA
    public function updateMeal($id, $data) {
        try {
            // Validate required fields
            if (empty($data['name']) || empty($data['price']) || empty($id)) {
                error_log("Meal update validation failed: Missing name, price, or ID");
                return false;
            }
            
            // Set default values for optional fields
            $data['description'] = $data['description'] ?? '';
            $data['category_id'] = !empty($data['category_id']) ? $data['category_id'] : null;
            $data['image_url'] = $data['image_url'] ?? '';
            $data['is_vegetarian'] = isset($data['is_vegetarian']) ? (int)$data['is_vegetarian'] : 0;
            $data['is_vegan'] = isset($data['is_vegan']) ? (int)$data['is_vegan'] : 0;
            $data['allergens'] = $data['allergens'] ?? '';
            $data['calories'] = $data['calories'] ?? 0;
            $data['prep_time_minutes'] = $data['preparation_time'] ?? 15;
            $data['is_available'] = isset($data['is_available']) ? (int)$data['is_available'] : 1;
            
            $query = "UPDATE meals SET name = :name, description = :description, price = :price, 
                      category_id = :category_id, image_url = :image_url, is_vegetarian = :is_vegetarian,
                      is_vegan = :is_vegan, allergens = :allergens, calories = :calories,
                      prep_time_minutes = :prep_time_minutes, is_available = :is_available
                      WHERE id = :id";
            
            $stmt = $this->conn->prepare($query);
            
            // Bind parameters with explicit types
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->bindParam(':name', $data['name'], PDO::PARAM_STR);
            $stmt->bindParam(':description', $data['description'], PDO::PARAM_STR);
            $stmt->bindParam(':price', $data['price'], PDO::PARAM_STR);
            $stmt->bindParam(':category_id', $data['category_id'], PDO::PARAM_INT);
            $stmt->bindParam(':image_url', $data['image_url'], PDO::PARAM_STR);
            $stmt->bindParam(':is_vegetarian', $data['is_vegetarian'], PDO::PARAM_INT);
            $stmt->bindParam(':is_vegan', $data['is_vegan'], PDO::PARAM_INT);
            $stmt->bindParam(':allergens', $data['allergens'], PDO::PARAM_STR);
            $stmt->bindParam(':calories', $data['calories'], PDO::PARAM_INT);
            $stmt->bindParam(':prep_time_minutes', $data['prep_time_minutes'], PDO::PARAM_INT);
            $stmt->bindParam(':is_available', $data['is_available'], PDO::PARAM_INT);
            
            $result = $stmt->execute();
            
            if (!$result) {
                error_log("Database error in updateMeal: " . print_r($stmt->errorInfo(), true));
                return false;
            }
            
            return true;
            
        } catch (PDOException $e) {
            error_log("PDO Exception in updateMeal: " . $e->getMessage());
            return false;
        } catch (Exception $e) {
            error_log("General Exception in updateMeal: " . $e->getMessage());
            return false;
        }
    }
    
    // Delete meal
    public function deleteMeal($id) {
        try {
            // Check if meal has orders
            $query = "SELECT COUNT(*) FROM order_items WHERE meal_id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            if ($stmt->fetchColumn() > 0) {
                // Don't delete, just mark as unavailable
                $query = "UPDATE meals SET is_available = 0 WHERE id = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':id', $id);
                return $stmt->execute();
            } else {
                // Safe to delete
                $query = "DELETE FROM meals WHERE id = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':id', $id);
                return $stmt->execute();
            }
        } catch (Exception $e) {
            error_log("Exception in deleteMeal: " . $e->getMessage());
            return false;
        }
    }
    
    // Toggle meal availability
    public function toggleAvailability($id) {
        try {
            $query = "UPDATE meals SET is_available = NOT is_available WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            return $stmt->execute();
        } catch (Exception $e) {
            error_log("Exception in toggleAvailability: " . $e->getMessage());
            return false;
        }
    }
    
    // Get meal statistics
    public function getMealStats($meal_id) {
        $stats = [];
        
        // Total orders
        $query = "SELECT COUNT(*) as total_orders, SUM(oi.quantity) as total_quantity,
                         SUM(oi.subtotal) as total_revenue
                  FROM order_items oi
                  JOIN orders o ON oi.order_id = o.id
                  WHERE oi.meal_id = :meal_id AND o.status != 'cancelled'";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stats['total_orders'] = $result['total_orders'] ?: 0;
        $stats['total_quantity'] = $result['total_quantity'] ?: 0;
        $stats['total_revenue'] = $result['total_revenue'] ?: 0;
        
        // This month's orders
        $query = "SELECT COUNT(*) as month_orders, SUM(oi.quantity) as month_quantity
                  FROM order_items oi
                  JOIN orders o ON oi.order_id = o.id
                  WHERE oi.meal_id = :meal_id AND o.status != 'cancelled'
                  AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stats['month_orders'] = $result['month_orders'] ?: 0;
        $stats['month_quantity'] = $result['month_quantity'] ?: 0;
        
        return $stats;
    }
    
    // Upload meal image
    public function uploadImage($file, $meal_id = null) {
        try {
            // Check if file was uploaded
            if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
                error_log("No file uploaded or file is empty");
                return false;
            }
            
            // Check for upload errors
            if ($file['error'] !== UPLOAD_ERR_OK) {
                error_log("File upload error: " . $file['error']);
                return false;
            }
            
            $target_dir = "../uploads/meals/";
            
            // Create directory if it doesn't exist
            if (!file_exists($target_dir)) {
                if (!mkdir($target_dir, 0777, true)) {
                    error_log("Failed to create upload directory: " . $target_dir);
                    return false;
                }
            }
            
            $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
            $file_name = ($meal_id ? "meal_" . $meal_id : "meal_" . uniqid()) . "." . $file_extension;
            $target_file = $target_dir . $file_name;
            
            // Check if image file is actual image
            $check = getimagesize($file["tmp_name"]);
            if ($check === false) {
                error_log("File is not a valid image");
                return false;
            }
            
            // Check file size (5MB limit)
            if ($file["size"] > 5000000) {
                error_log("File size too large: " . $file["size"]);
                return false;
            }
            
            // Allow certain file formats
            if (!in_array($file_extension, ["jpg", "jpeg", "png", "gif"])) {
                error_log("Invalid file extension: " . $file_extension);
                return false;
            }
            
            if (move_uploaded_file($file["tmp_name"], $target_file)) {
                return "uploads/meals/" . $file_name;
            } else {
                error_log("Failed to move uploaded file to: " . $target_file);
                return false;
            }
            
        } catch (Exception $e) {
            error_log("Exception in uploadImage: " . $e->getMessage());
            return false;
        }
    }
}
?>