<?php
class Menu {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Get all categories
    public function getCategories($active_only = true) {
        $query = "SELECT * FROM categories";
        if ($active_only) {
            $query .= " WHERE is_active = 1";
        }
        $query .= " ORDER BY display_order ASC, name ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get meals by category
    public function getMealsByCategory($category_id = null, $date = null) {
        $query = "SELECT m.*, c.name as category_name,
                         COALESCE(ma.is_available, m.is_available) as final_availability,
                         COALESCE(ma.special_price, m.price) as final_price,
                         ma.daily_stock
                  FROM meals m 
                  JOIN categories c ON m.category_id = c.id
                  LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = :date
                  WHERE m.is_available = 1 AND c.is_active = 1";
        
        if ($category_id) {
            $query .= " AND m.category_id = :category_id";
        }
        
        $query .= " ORDER BY c.display_order, m.name";
        
        $stmt = $this->conn->prepare($query);
        
        // Use today's date if none provided
        $check_date = $date ?: date('Y-m-d');
        $stmt->bindParam(':date', $check_date);
        
        if ($category_id) {
            $stmt->bindParam(':category_id', $category_id);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get single meal details
    public function getMeal($meal_id, $date = null) {
        $query = "SELECT m.*, c.name as category_name,
                         COALESCE(ma.is_available, m.is_available) as final_availability,
                         COALESCE(ma.special_price, m.price) as final_price,
                         ma.daily_stock
                  FROM meals m 
                  JOIN categories c ON m.category_id = c.id
                  LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = :date
                  WHERE m.id = :meal_id";
        
        $stmt = $this->conn->prepare($query);
        $check_date = $date ?: date('Y-m-d');
        $stmt->bindParam(':date', $check_date);
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->execute();
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // Add new meal (admin only)
    public function addMeal($data) {
        $query = "INSERT INTO meals (category_id, name, description, price, image_url, 
                                   is_vegetarian, is_vegan, allergens, calories, prep_time_minutes, daily_limit)
                  VALUES (:category_id, :name, :description, :price, :image_url, 
                         :is_vegetarian, :is_vegan, :allergens, :calories, :prep_time_minutes, :daily_limit)";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':category_id', $data['category_id']);
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':description', $data['description']);
        $stmt->bindParam(':price', $data['price']);
        $stmt->bindParam(':image_url', $data['image_url']);
        $stmt->bindParam(':is_vegetarian', $data['is_vegetarian'], PDO::PARAM_BOOL);
        $stmt->bindParam(':is_vegan', $data['is_vegan'], PDO::PARAM_BOOL);
        $stmt->bindParam(':allergens', $data['allergens']);
        $stmt->bindParam(':calories', $data['calories']);
        $stmt->bindParam(':prep_time_minutes', $data['prep_time_minutes']);
        $stmt->bindParam(':daily_limit', $data['daily_limit']);
        
        return $stmt->execute();
    }
    
    // Update meal
    public function updateMeal($meal_id, $data) {
        $query = "UPDATE meals SET 
                    category_id = :category_id,
                    name = :name,
                    description = :description,
                    price = :price,
                    image_url = :image_url,
                    is_vegetarian = :is_vegetarian,
                    is_vegan = :is_vegan,
                    allergens = :allergens,
                    calories = :calories,
                    prep_time_minutes = :prep_time_minutes,
                    daily_limit = :daily_limit,
                    is_available = :is_available
                  WHERE id = :meal_id";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->bindParam(':category_id', $data['category_id']);
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':description', $data['description']);
        $stmt->bindParam(':price', $data['price']);
        $stmt->bindParam(':image_url', $data['image_url']);
        $stmt->bindParam(':is_vegetarian', $data['is_vegetarian'], PDO::PARAM_BOOL);
        $stmt->bindParam(':is_vegan', $data['is_vegan'], PDO::PARAM_BOOL);
        $stmt->bindParam(':allergens', $data['allergens']);
        $stmt->bindParam(':calories', $data['calories']);
        $stmt->bindParam(':prep_time_minutes', $data['prep_time_minutes']);
        $stmt->bindParam(':daily_limit', $data['daily_limit']);
        $stmt->bindParam(':is_available', $data['is_available'], PDO::PARAM_BOOL);
        
        return $stmt->execute();
    }
    
    // Set meal availability for specific date
    public function setMealAvailability($meal_id, $date, $is_available, $special_price = null, $daily_stock = null) {
        $query = "INSERT INTO meal_availability (meal_id, available_date, is_available, special_price, daily_stock)
                  VALUES (:meal_id, :date, :is_available, :special_price, :daily_stock)
                  ON DUPLICATE KEY UPDATE 
                    is_available = :is_available,
                    special_price = :special_price,
                    daily_stock = :daily_stock";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':meal_id', $meal_id);
        $stmt->bindParam(':date', $date);
        $stmt->bindParam(':is_available', $is_available, PDO::PARAM_BOOL);
        $stmt->bindParam(':special_price', $special_price);
        $stmt->bindParam(':daily_stock', $daily_stock);
        
        return $stmt->execute();
    }
    
    // Search meals
    public function searchMeals($search_term, $category_id = null, $filters = []) {
        $query = "SELECT m.*, c.name as category_name,
                         COALESCE(ma.is_available, m.is_available) as final_availability,
                         COALESCE(ma.special_price, m.price) as final_price
                  FROM meals m 
                  JOIN categories c ON m.category_id = c.id
                  LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
                  WHERE m.is_available = 1 AND c.is_active = 1";
        
        $params = [];
        
        if ($search_term) {
            $query .= " AND (m.name LIKE :search OR m.description LIKE :search)";
            $params[':search'] = '%' . $search_term . '%';
        }
        
        if ($category_id) {
            $query .= " AND m.category_id = :category_id";
            $params[':category_id'] = $category_id;
        }
        
        if (isset($filters['vegetarian']) && $filters['vegetarian']) {
            $query .= " AND m.is_vegetarian = 1";
        }
        
        if (isset($filters['vegan']) && $filters['vegan']) {
            $query .= " AND m.is_vegan = 1";
        }
        
        if (isset($filters['max_price']) && $filters['max_price']) {
            $query .= " AND COALESCE(ma.special_price, m.price) <= :max_price";
            $params[':max_price'] = $filters['max_price'];
        }
        
        $query .= " ORDER BY m.name";
        
        $stmt = $this->conn->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>