<?php
// classes/Auth.php
class Auth {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    // Helper method to safely start session
    private function safeSessionStart() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
    
    public function register($data) {
        $query = "INSERT INTO users (student_id, email, password_hash, first_name, last_name, phone) 
                  VALUES (:student_id, :email, :password_hash, :first_name, :last_name, :phone)";
        
        $stmt = $this->conn->prepare($query);
        
        // Hash password
        $password_hash = password_hash($data['password'], PASSWORD_DEFAULT);
        
        $stmt->bindParam(':student_id', $data['student_id']);
        $stmt->bindParam(':email', $data['email']);
        $stmt->bindParam(':password_hash', $password_hash);
        $stmt->bindParam(':first_name', $data['first_name']);
        $stmt->bindParam(':last_name', $data['last_name']);
        $stmt->bindParam(':phone', $data['phone']);
        
        try {
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Registration successful'];
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) { // Duplicate entry
                return ['success' => false, 'message' => 'Email or Student ID already exists'];
            }
            return ['success' => false, 'message' => 'Registration failed'];
        }
        
        return ['success' => false, 'message' => 'Registration failed'];
    }
    
    public function login($email, $password) {
        $query = "SELECT id, student_id, email, password_hash, first_name, last_name, role, account_balance, is_active 
                  FROM users WHERE email = :email AND is_active = 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($password, $user['password_hash'])) {
                // Start session and store user data
                $this->safeSessionStart();
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['student_id'] = $user['student_id'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name'] = $user['last_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['account_balance'] = $user['account_balance'];
                $_SESSION['logged_in'] = true;
                
                return ['success' => true, 'user' => $user];
            }
        }
        
        return ['success' => false, 'message' => 'Invalid email or password'];
    }
    
    public function logout() {
        $this->safeSessionStart();
        
        // Unset all session variables
        $_SESSION = array();
        
        // Delete the session cookie if it exists
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        // Destroy the session
        session_destroy();
        
        return ['success' => true, 'message' => 'Logged out successfully'];
    }
    
    public function isLoggedIn() {
        $this->safeSessionStart();
        return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
    }
    
    public function getCurrentUser() {
        $this->safeSessionStart();
        if ($this->isLoggedIn()) {
            return [
                'id' => $_SESSION['user_id'],
                'student_id' => $_SESSION['student_id'],
                'email' => $_SESSION['email'],
                'first_name' => $_SESSION['first_name'],
                'last_name' => $_SESSION['last_name'],
                'role' => $_SESSION['role'],
                'account_balance' => $_SESSION['account_balance']
            ];
        }
        return null;
    }
    
    public function isAdmin() {
        $this->safeSessionStart();
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
    
    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header('Location: login.php');
            exit();
        }
    }
    
    public function requireAdmin() {
        $this->requireLogin();
        if (!$this->isAdmin()) {
            header('Location: index.php');
            exit();
        }
    }
    
    public function updateAccountBalance($user_id, $new_balance) {
        $query = "UPDATE users SET account_balance = :balance WHERE id = :user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':balance', $new_balance);
        $stmt->bindParam(':user_id', $user_id);
        
        if ($stmt->execute()) {
            // Update session balance if it's current user
            $this->safeSessionStart();
            if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $user_id) {
                $_SESSION['account_balance'] = $new_balance;
            }
            return true;
        }
        return false;
    }
}
?>