<?php
// classes/Admin.php
class Admin {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Dashboard statistics
    public function getDashboardStats() {
        $stats = [];
        
        // Today's orders
        $query = "SELECT COUNT(*) as count, SUM(total_amount) as revenue 
                  FROM orders WHERE DATE(created_at) = CURDATE()";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $today = $stmt->fetch(PDO::FETCH_ASSOC);
        $stats['today_orders'] = $today['count'];
        $stats['today_revenue'] = $today['revenue'] ?: 0;
        
        // Pending orders
        $query = "SELECT COUNT(*) as count FROM orders WHERE status = 'pending'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['pending_orders'] = $stmt->fetchColumn();
        
        // Orders being prepared
        $query = "SELECT COUNT(*) as count FROM orders WHERE status = 'preparing'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['preparing_orders'] = $stmt->fetchColumn();
        
        // Ready for pickup
        $query = "SELECT COUNT(*) as count FROM orders WHERE status = 'ready'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['ready_orders'] = $stmt->fetchColumn();
        
        // Total active meals
        $query = "SELECT COUNT(*) as count FROM meals WHERE is_available = 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['active_meals'] = $stmt->fetchColumn();
        
        // Total users
        $query = "SELECT COUNT(*) as count FROM users WHERE role = 'student' AND is_active = 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['total_users'] = $stmt->fetchColumn();
        
        // This week's revenue
        $query = "SELECT SUM(total_amount) as revenue 
                  FROM orders 
                  WHERE YEARWEEK(created_at) = YEARWEEK(NOW()) AND payment_status = 'paid'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['week_revenue'] = $stmt->fetchColumn() ?: 0;
        
        return $stats;
    }
    
    // Get recent orders
    public function getRecentOrders($limit = 10) {
        $query = "SELECT o.*, u.first_name, u.last_name, u.student_id,
                         COUNT(oi.id) as item_count
                  FROM orders o
                  JOIN users u ON o.user_id = u.id
                  LEFT JOIN order_items oi ON o.id = oi.order_id
                  GROUP BY o.id
                  ORDER BY o.created_at DESC
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get all orders with filters
    public function getOrders($filters = []) {
        $query = "SELECT o.*, u.first_name, u.last_name, u.student_id, u.email,
                         COUNT(oi.id) as item_count
                  FROM orders o
                  JOIN users u ON o.user_id = u.id
                  LEFT JOIN order_items oi ON o.id = oi.order_id
                  WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['status'])) {
            $query .= " AND o.status = :status";
            $params[':status'] = $filters['status'];
        }
        
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(o.created_at) >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(o.created_at) <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }
        
        if (!empty($filters['search'])) {
            $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search 
                            OR u.student_id LIKE :search OR o.order_number LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        
        $query .= " GROUP BY o.id ORDER BY o.created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Update order status
    public function updateOrderStatus($order_id, $new_status, $admin_id, $notes = '') {
        try {
            $this->conn->beginTransaction();
            
            // Update order status
            $query = "UPDATE orders SET status = :status, updated_at = NOW() WHERE id = :order_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':status', $new_status);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            
            // Add to status history
            $query = "INSERT INTO order_status_history (order_id, status, changed_by, notes) 
                      VALUES (:order_id, :status, :admin_id, :notes)";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':status', $new_status);
            $stmt->bindParam(':admin_id', $admin_id);
            $stmt->bindParam(':notes', $notes);
            $stmt->execute();
            
            // Set estimated ready time if status is preparing
            if ($new_status === 'preparing') {
                $query = "UPDATE orders SET estimated_ready_time = DATE_ADD(NOW(), INTERVAL 20 MINUTE) 
                          WHERE id = :order_id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
            }
            
            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollback();
            return false;
        }
    }
    
    // Get order details
    public function getOrderDetails($order_id) {
        $query = "SELECT o.*, u.first_name, u.last_name, u.student_id, u.email, u.phone
                  FROM orders o
                  JOIN users u ON o.user_id = u.id
                  WHERE o.id = :order_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':order_id', $order_id);
        $stmt->execute();
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            // Get order items
            $query = "SELECT oi.*, m.name as meal_name, m.image_url
                      FROM order_items oi
                      JOIN meals m ON oi.meal_id = m.id
                      WHERE oi.order_id = :order_id";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            $order['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get status history
            $query = "SELECT osh.*, u.first_name as admin_name
                      FROM order_status_history osh
                      LEFT JOIN users u ON osh.changed_by = u.id
                      WHERE osh.order_id = :order_id
                      ORDER BY osh.created_at DESC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();
            $order['status_history'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return $order;
    }
    
    // Revenue reports
    public function getRevenueReport($period = 'week') {
        switch ($period) {
            case 'today':
                $query = "SELECT DATE(created_at) as period, SUM(total_amount) as revenue, COUNT(*) as orders
                          FROM orders WHERE DATE(created_at) = CURDATE() AND payment_status = 'paid'
                          GROUP BY DATE(created_at)";
                break;
            case 'week':
                $query = "SELECT DATE(created_at) as period, SUM(total_amount) as revenue, COUNT(*) as orders
                          FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND payment_status = 'paid'
                          GROUP BY DATE(created_at) ORDER BY period";
                break;
            case 'month':
                $query = "SELECT DATE(created_at) as period, SUM(total_amount) as revenue, COUNT(*) as orders
                          FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND payment_status = 'paid'
                          GROUP BY DATE(created_at) ORDER BY period";
                break;
            default:
                $query = "SELECT DATE(created_at) as period, SUM(total_amount) as revenue, COUNT(*) as orders
                          FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND payment_status = 'paid'
                          GROUP BY DATE(created_at) ORDER BY period";
        }
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Popular meals report
    public function getPopularMeals($limit = 10) {
        $query = "SELECT m.name, m.price, COUNT(oi.id) as order_count, 
                         SUM(oi.quantity) as total_quantity,
                         SUM(oi.subtotal) as total_revenue
                  FROM order_items oi
                  JOIN meals m ON oi.meal_id = m.id
                  JOIN orders o ON oi.order_id = o.id
                  WHERE o.status != 'cancelled' AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                  GROUP BY m.id
                  ORDER BY total_quantity DESC
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}?>