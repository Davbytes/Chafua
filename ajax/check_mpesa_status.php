<?php
/**
 * Check M-Pesa Payment Status
 * File: ajax/check_mpesa_status.php
 */

session_start();
require_once '../config/database.php';
require_once '../classes/Auth.php';

header('Content-Type: application/json');

try {
    // Initialize database and auth
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    
    // Check if user is logged in
    if (!$auth->isLoggedIn()) {
        throw new Exception('User not authenticated');
    }
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['checkout_request_id']) || !isset($input['order_id'])) {
        throw new Exception('Invalid request data');
    }
    
    $checkout_request_id = $input['checkout_request_id'];
    $order_id = $input['order_id'];
    
    // Check STK request status
    $stk_query = "SELECT sr.*, o.order_number 
                  FROM mpesa_stk_requests sr
                  JOIN orders o ON sr.order_id = o.id
                  WHERE sr.checkout_request_id = :checkout_request_id 
                  AND sr.order_id = :order_id";
    
    $stmt = $db->prepare($stk_query);
    $stmt->execute([
        ':checkout_request_id' => $checkout_request_id,
        ':order_id' => $order_id
    ]);
    
    $stk_request = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$stk_request) {
        echo json_encode([
            'status' => 'failed',
            'message' => 'STK request not found'
        ]);
        exit;
    }