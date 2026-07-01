<?php
// classes/Users.php
class Users {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Get all users with filters and pagination
    public function getAllUsers($filters = [], $limit = 20, $offset = 0) {
        $query = "SELECT u.*, 
                         COUNT(DISTINCT o.id) as total_orders,
                         SUM(CASE WHEN o.payment_status = 'paid' THEN o.total_amount ELSE 0 END) as total_spent
                  FROM users u
                  LEFT JOIN orders o ON u.id = o.user_id
                  WHERE 1=1";
        
        $params = [];
        
        // Apply filters
        if (!empty($filters['search'])) {
            $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search 
                            OR u.email LIKE :search OR u.student_id LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        
        if (!empty($filters['role'])) {
            $query .= " AND u.role = :role";
            $params[':role'] = $filters['role'];
        }
        
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query .= " AND u.is_active = :is_active";
            $params[':is_active'] = (int)$filters['is_active'];
        }
        
        $query .= " GROUP BY u.id ORDER BY u.created_at DESC LIMIT :limit OFFSET :offset";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get total users count for pagination
    public function getTotalUsersCount($filters = []) {
        $query = "SELECT COUNT(DISTINCT u.id) as total FROM users u WHERE 1=1";
        $params = [];
        
        // Apply same filters as getAllUsers
        if (!empty($filters['search'])) {
            $query .= " AND (u.first_name LIKE :search OR u.last_name LIKE :search 
                            OR u.email LIKE :search OR u.student_id LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        
        if (!empty($filters['role'])) {
            $query .= " AND u.role = :role";
            $params[':role'] = $filters['role'];
        }
        
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query .= " AND u.is_active = :is_active";
            $params[':is_active'] = (int)$filters['is_active'];
        }
        
        $stmt = $this->conn->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        return $stmt->fetchColumn();
    }
    
    // Get user statistics
    public function getUserStats() {
        $stats = [];
        
        // Total users
        $query = "SELECT COUNT(*) as total FROM users";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['total_users'] = $stmt->fetchColumn();
        
        // Active users
        $query = "SELECT COUNT(*) as active FROM users WHERE is_active = 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['active_users'] = $stmt->fetchColumn();
        
        // Students
        $query = "SELECT COUNT(*) as students FROM users WHERE role = 'student'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['students'] = $stmt->fetchColumn();
        
        // Staff
        $query = "SELECT COUNT(*) as staff FROM users WHERE role IN ('staff', 'admin')";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['staff'] = $stmt->fetchColumn();
        
        return $stats;
    }
    
    // Get user roles
    public function getUserRoles() {
        $query = "SELECT DISTINCT role FROM users ORDER BY role";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    
    // Toggle user status
    public function toggleUserStatus($user_id) {
        try {
            $query = "UPDATE users SET is_active = NOT is_active WHERE id = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            return $stmt->execute();
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Set user status
    public function setUserStatus($user_id, $status) {
        try {
            $query = "UPDATE users SET is_active = :status WHERE id = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':status', $status, PDO::PARAM_INT);
            return $stmt->execute();
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Update user role
    public function updateUserRole($user_id, $new_role) {
        try {
            $allowed_roles = ['student', 'staff', 'admin'];
            if (!in_array($new_role, $allowed_roles)) {
                return false;
            }
            
            $query = "UPDATE users SET role = :role WHERE id = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':role', $new_role);
            $stmt->bindParam(':user_id', $user_id);
            return $stmt->execute();
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Delete user
    public function deleteUser($user_id) {
        try {
            // Check if user has orders
            $query = "SELECT COUNT(*) FROM orders WHERE user_id = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            
            if ($stmt->fetchColumn() > 0) {
                // Don't delete users with orders, just deactivate them
                return $this->setUserStatus($user_id, 0);
            }
            
            // Delete user if no orders
            $query = "DELETE FROM users WHERE id = :user_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            return $stmt->execute();
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Create new user
    public function createUser($userData) {
        try {
            // Validate required fields
            $required_fields = ['first_name', 'last_name', 'email', 'role', 'password'];
            foreach ($required_fields as $field) {
                if (empty($userData[$field])) {
                    return false;
                }
            }
            
            // Check if email already exists
            $query = "SELECT COUNT(*) FROM users WHERE email = :email";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':email', $userData['email']);
            $stmt->execute();
            
            if ($stmt->fetchColumn() > 0) {
                return false; // Email already exists
            }
            
            // Check if student_id already exists (if provided)
            if (!empty($userData['student_id'])) {
                $query = "SELECT COUNT(*) FROM users WHERE student_id = :student_id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':student_id', $userData['student_id']);
                $stmt->execute();
                
                if ($stmt->fetchColumn() > 0) {
                    return false; // Student ID already exists
                }
            }
            
            // Hash password
            $hashed_password = password_hash($userData['password'], PASSWORD_DEFAULT);
            
            // Insert new user
            $query = "INSERT INTO users (first_name, last_name, email, phone, student_id, role, password, is_active, created_at) 
                      VALUES (:first_name, :last_name, :email, :phone, :student_id, :role, :password, 1, NOW())";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':first_name', $userData['first_name']);
            $stmt->bindParam(':last_name', $userData['last_name']);
            $stmt->bindParam(':email', $userData['email']);
            $stmt->bindParam(':phone', $userData['phone']);
            $stmt->bindParam(':student_id', $userData['student_id']);
            $stmt->bindParam(':role', $userData['role']);
            $stmt->bindParam(':password', $hashed_password);
            
            return $stmt->execute();
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Get user details with recent orders
    public function getUserDetails($user_id) {
        $query = "SELECT u.*, 
                         COUNT(DISTINCT o.id) as total_orders,
                         SUM(CASE WHEN o.payment_status = 'paid' THEN o.total_amount ELSE 0 END) as total_spent
                  FROM users u
                  LEFT JOIN orders o ON u.id = o.user_id
                  WHERE u.id = :user_id
                  GROUP BY u.id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            // Get recent orders
            $query = "SELECT order_number, status, total_amount, created_at 
                      FROM orders 
                      WHERE user_id = :user_id 
                      ORDER BY created_at DESC 
                      LIMIT 5";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            $user['recent_orders'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return $user;
    }
    
    // Update user information
    public function updateUser($user_id, $userData) {
        try {
            $query = "UPDATE users SET 
                        first_name = :first_name,
                        last_name = :last_name,
                        email = :email,
                        phone = :phone,
                        student_id = :student_id,
                        role = :role,
                        updated_at = NOW()
                      WHERE id = :user_id";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':first_name', $userData['first_name']);
            $stmt->bindParam(':last_name', $userData['last_name']);
            $stmt->bindParam(':email', $userData['email']);
            $stmt->bindParam(':phone', $userData['phone']);
            $stmt->bindParam(':student_id', $userData['student_id']);
            $stmt->bindParam(':role', $userData['role']);
            
            return $stmt->execute();
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Get user login history
    public function getUserLoginHistory($user_id, $limit = 10) {
        $query = "SELECT login_time, ip_address, user_agent 
                  FROM user_login_history 
                  WHERE user_id = :user_id 
                  ORDER BY login_time DESC 
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Export users to CSV
    public function exportUsersToCSV($filters = []) {
        $users = $this->getAllUsers($filters, 10000, 0); // Get all users
        
        $filename = 'users_export_' . date('Y-m-d_H-i-s') . '.csv';
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // Add CSV headers
        fputcsv($output, [
            'ID', 'First Name', 'Last Name', 'Email', 'Phone', 
            'Student ID', 'Role', 'Status', 'Total Orders', 
            'Total Spent', 'Created At', 'Last Login'
        ]);
        
        // Add user data
        foreach ($users as $user) {
            fputcsv($output, [
                $user['id'],
                $user['first_name'],
                $user['last_name'],
                $user['email'],
                $user['phone'],
                $user['student_id'],
                $user['role'],
                $user['is_active'] ? 'Active' : 'Inactive',
                $user['total_orders'],
                $user['total_spent'],
                $user['created_at'],
                $user['last_login']
            ]);
        }
        
        fclose($output);
        exit();
    }
}
?>