<?php
// classes/Category.php
class Category {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Get all categories
    public function getAllCategories($include_inactive = false) {
        $query = "SELECT * FROM categories";
        
        if (!$include_inactive) {
            $query .= " WHERE is_active = 1";
        }
        
        $query .= " ORDER BY display_order ASC, name ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get category by ID
    public function getCategoryById($id) {
        $query = "SELECT * FROM categories WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Create new category
    public function createCategory($name, $description, $display_order = 0, $is_active = 1) {
        try {
            // Check if category name already exists
            $check_query = "SELECT id FROM categories WHERE name = :name";
            $check_stmt = $this->conn->prepare($check_query);
            $check_stmt->bindParam(':name', $name);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                return ['success' => false, 'message' => 'Category name already exists'];
            }
            
            // If display_order is 0, set it as the next available order
            if ($display_order == 0) {
                $order_query = "SELECT MAX(display_order) + 1 as next_order FROM categories";
                $order_stmt = $this->conn->prepare($order_query);
                $order_stmt->execute();
                $result = $order_stmt->fetch(PDO::FETCH_ASSOC);
                $display_order = $result['next_order'] ?: 1;
            }
            
            $query = "INSERT INTO categories (name, description, display_order, is_active) 
                      VALUES (:name, :description, :display_order, :is_active)";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':display_order', $display_order);
            $stmt->bindParam(':is_active', $is_active);
            
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Category created successfully', 'id' => $this->conn->lastInsertId()];
            }
            
            return ['success' => false, 'message' => 'Failed to create category'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }
    
    // Update category
    public function updateCategory($id, $name, $description, $display_order, $is_active) {
        try {
            // Check if category name already exists (excluding current category)
            $check_query = "SELECT id FROM categories WHERE name = :name AND id != :id";
            $check_stmt = $this->conn->prepare($check_query);
            $check_stmt->bindParam(':name', $name);
            $check_stmt->bindParam(':id', $id);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                return ['success' => false, 'message' => 'Category name already exists'];
            }
            
            $query = "UPDATE categories 
                      SET name = :name, description = :description, 
                          display_order = :display_order, is_active = :is_active,
                          updated_at = NOW()
                      WHERE id = :id";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':display_order', $display_order);
            $stmt->bindParam(':is_active', $is_active);
            
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Category updated successfully'];
            }
            
            return ['success' => false, 'message' => 'Failed to update category'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }
    
    // Delete category (soft delete)
    public function deleteCategory($id) {
        try {
            // Check if category has meals
            $meal_check = "SELECT COUNT(*) FROM meals WHERE category_id = :id";
            $meal_stmt = $this->conn->prepare($meal_check);
            $meal_stmt->bindParam(':id', $id);
            $meal_stmt->execute();
            $meal_count = $meal_stmt->fetchColumn();
            
            if ($meal_count > 0) {
                return ['success' => false, 'message' => 'Cannot delete category with existing meals. Please move or delete meals first.'];
            }
            
            // Soft delete by setting is_active to 0
            $query = "UPDATE categories SET is_active = 0, updated_at = NOW() WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Category deleted successfully'];
            }
            
            return ['success' => false, 'message' => 'Failed to delete category'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }
    
    // Reorder categories
    public function reorderCategories($category_orders) {
        try {
            $this->conn->beginTransaction();
            
            foreach ($category_orders as $id => $order) {
                $query = "UPDATE categories SET display_order = :order WHERE id = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':order', $order);
                $stmt->bindParam(':id', $id);
                $stmt->execute();
            }
            
            $this->conn->commit();
            return ['success' => true, 'message' => 'Categories reordered successfully'];
            
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }
    
    // Get category statistics
    public function getCategoryStats($id) {
        $query = "SELECT 
                    c.name,
                    COUNT(m.id) as total_meals,
                    COUNT(CASE WHEN m.is_available = 1 THEN 1 END) as active_meals,
                    AVG(m.price) as avg_price,
                    SUM(CASE WHEN oi.id IS NOT NULL THEN oi.quantity ELSE 0 END) as total_orders
                  FROM categories c
                  LEFT JOIN meals m ON c.id = m.category_id
                  LEFT JOIN order_items oi ON m.id = oi.meal_id
                  LEFT JOIN orders o ON oi.order_id = o.id AND o.status != 'cancelled'
                  WHERE c.id = :id
                  GROUP BY c.id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Get categories with meal counts
    public function getCategoriesWithMealCounts() {
        $query = "SELECT 
                    c.*,
                    COUNT(m.id) as meal_count,
                    COUNT(CASE WHEN m.is_available = 1 THEN 1 END) as active_meal_count
                  FROM categories c
                  LEFT JOIN meals m ON c.id = m.category_id
                  WHERE c.is_active = 1
                  GROUP BY c.id
                  ORDER BY c.display_order ASC, c.name ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>