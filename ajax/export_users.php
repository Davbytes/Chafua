<?php
// admin/export_users.php
require_once '../middleware/auth_middleware.php';
require_once '../classes/Users.php';

// Check admin authentication
$auth = checkAdminAuth();

try {
    // Initialize database and Users class
    $database = new Database();
    $db = $database->getConnection();
    $users = new Users($db);
    
    // Get filters from request
    $filters = [];
    if (!empty($_GET['search'])) {
        $filters['search'] = $_GET['search'];
    }
    if (!empty($_GET['role'])) {
        $filters['role'] = $_GET['role'];
    }
    if (isset($_GET['status'])) {
        $filters['is_active'] = $_GET['status'];
    }
    
    // Export users to CSV
    $users->exportUsersToCSV($filters);
    
} catch (Exception $e) {
    // Redirect back with error message
    header('Location: users.php?error=' . urlencode('Export failed: ' . $e->getMessage()));
    exit();
}
?>