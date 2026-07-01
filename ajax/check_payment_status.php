<?php
// ajax/check_payment_status.php
require_once '../config/database.php';
require_once '../classes/Auth.php';
require_once '../classes/Cart.php';

header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);
    $cart = new Cart($db);

    // Check if user is logged in
    if (!$auth->isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Please log in to continue']);
        exit;
    }

    $current_user = $auth->getCurrentUser();
    $user_id = $current_user['id'];

    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    $checkout_request_id = $input['checkout_request_id'] ?? '';
    $order_id = $input['order_id'] ?? '';

    if (empty($checkout_request_id) || empty($order_id)) {
        echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
        exit;
    }

    // Verify order belongs to current user
    $order_query = "SELECT o.*, pt.status as payment_status, pt.result_code, pt.mpesa_receipt_number 
                    FROM orders o 
                    LEFT JOIN payment_transactions pt ON o.id = pt.order_id 
                    WHERE o.id = :order_id AND o.user_id = :user_id AND o.checkout_request_id = :checkout_request_id";
    
    $stmt = $db->prepare($order_query);
    $stmt->bindParam(':order_id', $order_id);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->bindParam(':checkout_request_id', $checkout_request_id);
    $stmt->execute();
    
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    // If payment is already completed, return success
    if ($order['payment_status'] === 'paid' && $order['payment_status'] === 'paid') {
        echo json_encode([
            'payment_complete' => true,
            'success' => true,
            'message' => 'Payment completed successfully',
            'order_number' => $order['order_number'],
            'mpesa_receipt' => $order['mpesa_receipt_number']
        ]);
        exit;
    }

    // If payment failed, return failure
    if ($order['payment_status'] === 'failed') {
        echo json_encode([
            'payment_complete' => true,
            'success' => false,
            'message' => 'Payment failed. Please try again.'
        ]);
        exit;
    }

    // Check payment status via M-Pesa API
    $consumer_key = '9FMXAygwQ0bDQHbFBZhoRTXCPNNH1LlgS0MGdhlpdAnKS4Vm'; // Replace with your actual consumer key
        $consumer_secret = 'c9sjxSG0tvwGw8ealvcGG1jBV8NvJH2BonZR190axHLJdLcdTBRQvvQaS3cqzCUS'; // Replace with your actual consumer secret
        $business_shortcode = '174379'; // Replace with your actual shortcode
        $passkey = 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919'; // Replace with your actual passkey

    // Generate access token
    $auth_url = 'https://sandbox-api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';
    // For production: $auth_url = 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';
    
    $credentials = base64_encode($consumer_key . ':' . $consumer_secret);
    
    $ch = curl_init($auth_url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . $credentials]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $auth_response = curl_exec($ch);
    curl_close($ch);
    
    $auth_data = json_decode($auth_response, true);
    
    if (!isset($auth_data['access_token'])) {
        // If we can't get access token, just return pending status
        echo json_encode(['payment_complete' => false, 'message' => 'Checking payment status...']);
        exit;
    }
    
    $access_token = $auth_data['access_token'];

    // Query STK Push status
    $timestamp = date('YmdHis');
    $password = base64_encode($business_shortcode . $passkey . $timestamp);
    
    $query_url = 'https://sandbox-api.safaricom.co.ke/mpesa/stkpushquery/v1/query';
    // For production: $query_url = 'https://api.safaricom.co.ke/mpesa/stkpushquery/v1/query';
    
    $query_data = [
        'BusinessShortCode' => $business_shortcode,
        'Password' => $password,
        'Timestamp' => $timestamp,
        'CheckoutRequestID' => $checkout_request_id
    ];
    
    $ch = curl_init($query_url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $access_token,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($query_data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $query_response = curl_exec($ch);
    curl_close($ch);
    
    $query_result = json_decode($query_response, true);
    
    if (isset($query_result['ResultCode'])) {
        $result_code = $query_result['ResultCode'];
        $result_desc = $query_result['ResultDesc'] ?? '';
        
        // Start transaction for database updates
        $db->beginTransaction();
        
        try {
            if ($result_code == '0') {
                // Payment successful
                $mpesa_receipt = $query_result['MpesaReceiptNumber'] ?? '';
                
                // Update payment transaction
                $update_payment_query = "UPDATE payment_transactions 
                                       SET status = 'success', result_code = :result_code, result_desc = :result_desc, 
                                           mpesa_receipt_number = :mpesa_receipt, transaction_date = NOW()
                                       WHERE checkout_request_id = :checkout_request_id";
                
                $stmt = $db->prepare($update_payment_query);
                $stmt->bindParam(':result_code', $result_code);
                $stmt->bindParam(':result_desc', $result_desc);
                $stmt->bindParam(':mpesa_receipt', $mpesa_receipt);
                $stmt->bindParam(':checkout_request_id', $checkout_request_id);
                $stmt->execute();
                
                // Update order
                $update_order_query = "UPDATE orders 
                                     SET payment_status = 'paid', status = 'confirmed', 
                                         mpesa_receipt_number = :mpesa_receipt, payment_reference = :mpesa_receipt
                                     WHERE id = :order_id";
                
                $stmt = $db->prepare($update_order_query);
                $stmt->bindParam(':mpesa_receipt', $mpesa_receipt);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                
                // Clear user's cart
                $cart->clearCart($user_id);
                
                $db->commit();
                
                echo json_encode([
                    'payment_complete' => true,
                    'success' => true,
                    'message' => 'Payment completed successfully',
                    'order_number' => $order['order_number'],
                    'mpesa_receipt' => $mpesa_receipt
                ]);
                
            } elseif ($result_code == '1032') {
                // User cancelled
                $update_payment_query = "UPDATE payment_transactions 
                                       SET status = 'cancelled', result_code = :result_code, result_desc = :result_desc
                                       WHERE checkout_request_id = :checkout_request_id";
                
                $stmt = $db->prepare($update_payment_query);
                $stmt->bindParam(':result_code', $result_code);
                $stmt->bindParam(':result_desc', $result_desc);
                $stmt->bindParam(':checkout_request_id', $checkout_request_id);
                $stmt->execute();
                
                // Update order
                $update_order_query = "UPDATE orders SET payment_status = 'failed', status = 'cancelled' WHERE id = :order_id";
                $stmt = $db->prepare($update_order_query);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                
                $db->commit();
                
                echo json_encode([
                    'payment_complete' => true,
                    'success' => false,
                    'message' => 'Payment was cancelled by user'
                ]);
                
            } elseif (in_array($result_code, ['1', '1001', '1019', '1037', '1025'])) {
                // Payment failed
                $update_payment_query = "UPDATE payment_transactions 
                                       SET status = 'failed', result_code = :result_code, result_desc = :result_desc
                                       WHERE checkout_request_id = :checkout_request_id";
                
                $stmt = $db->prepare($update_payment_query);
                $stmt->bindParam(':result_code', $result_code);
                $stmt->bindParam(':result_desc', $result_desc);
                $stmt->bindParam(':checkout_request_id', $checkout_request_id);
                $stmt->execute();
                
                // Update order
                $update_order_query = "UPDATE orders SET payment_status = 'failed' WHERE id = :order_id";
                $stmt = $db->prepare($update_order_query);
                $stmt->bindParam(':order_id', $order_id);
                $stmt->execute();
                
                $db->commit();
                
                echo json_encode([
                    'payment_complete' => true,
                    'success' => false,
                    'message' => 'Payment failed: ' . $result_desc
                ]);
                
            } else {
                // Still pending or unknown status
                $db->rollBack();
                echo json_encode([
                    'payment_complete' => false,
                    'message' => 'Payment is still being processed...'
                ]);
            }
            
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
        
    } else {
        // STK Push still pending
        echo json_encode([
            'payment_complete' => false,
            'message' => 'Waiting for payment confirmation...'
        ]);
    }

} catch (Exception $e) {
    error_log('Payment status check error: ' . $e->getMessage());
    echo json_encode([
        'payment_complete' => false,
        'message' => 'Error checking payment status'
    ]);
}
?>