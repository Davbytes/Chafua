<?php
// ajax/initiate_payment.php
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
    $phone_number = $input['phone_number'] ?? '';

    // Validate phone number
    if (empty($phone_number)) {
        echo json_encode(['success' => false, 'message' => 'Phone number is required']);
        exit;
    }

    // Validate phone number format
    if (!preg_match('/^254[0-9]{9}$/', $phone_number)) {
        echo json_encode(['success' => false, 'message' => 'Invalid phone number format. Use 254XXXXXXXXX']);
        exit;
    }

    // Get cart items and total
    $cart_items = $cart->getCartItems($user_id);
    if (empty($cart_items)) {
        echo json_encode(['success' => false, 'message' => 'Your cart is empty']);
        exit;
    }

    $cart_total = $cart->getCartTotal($user_id);
    if ($cart_total <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid cart total']);
        exit;
    }

    // Check if any items are unavailable
    foreach ($cart_items as $item) {
        if (!$item['is_available']) {
            echo json_encode([
                'success' => false, 
                'message' => 'Some items in your cart are no longer available. Please review your cart.'
            ]);
            exit;
        }
    }

    // Generate unique order number
    $order_number = 'ORD' . date('YmdHis') . str_pad($user_id, 4, '0', STR_PAD_LEFT);

    // Start transaction
    $db->beginTransaction();

    try {
        // Create order record
        $order_query = "INSERT INTO orders (order_number, user_id, total_amount, status, payment_method, payment_status, phone_number) 
                        VALUES (:order_number, :user_id, :total_amount, 'pending', 'mpesa', 'pending', :phone_number)";
        
        $stmt = $db->prepare($order_query);
        $stmt->bindParam(':order_number', $order_number);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':total_amount', $cart_total);
        $stmt->bindParam(':phone_number', $phone_number);
        $stmt->execute();
        
        $order_id = $db->lastInsertId();

        // Create order items
        foreach ($cart_items as $item) {
            $order_item_query = "INSERT INTO order_items (order_id, meal_id, quantity, unit_price, subtotal, meal_name, meal_description) 
                                VALUES (:order_id, :meal_id, :quantity, :unit_price, :subtotal, :meal_name, :meal_description)";
            
            $stmt = $db->prepare($order_item_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':meal_id', $item['meal_id']);
            $stmt->bindParam(':quantity', $item['quantity']);
            $stmt->bindParam(':unit_price', $item['price']);
            $stmt->bindParam(':subtotal', $item['subtotal']);
            $stmt->bindParam(':meal_name', $item['name']);
            $stmt->bindParam(':meal_description', $item['description']);
            $stmt->execute();
        }

        // M-Pesa STK Push Configuration
        $consumer_key = '9FMXAygwQ0bDQHbFBZhoRTXCPNNH1LlgS0MGdhlpdAnKS4Vm'; // Replace with your actual consumer key
        $consumer_secret = 'c9sjxSG0tvwGw8ealvcGG1jBV8NvJH2BonZR190axHLJdLcdTBRQvvQaS3cqzCUS'; // Replace with your actual consumer secret
        $business_shortcode = '174379'; // Replace with your actual shortcode
        $passkey = 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919'; // Replace with your actual passkey
        $callback_url = 'https://yourdomain.com/mpesa_callback.php'; // Replace with your callback URL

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
            throw new Exception('Failed to get M-Pesa access token');
        }
        
        $access_token = $auth_data['access_token'];

        // Prepare STK Push
        $timestamp = date('YmdHis');
        $password = base64_encode($business_shortcode . $passkey . $timestamp);
        
        $stk_url = 'https://sandbox-api.safaricom.co.ke/mpesa/stkpush/v1/processrequest';
        // For production: $stk_url = 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest';
        
        $stk_data = [
            'BusinessShortCode' => $business_shortcode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => (int)$cart_total,
            'PartyA' => $phone_number,
            'PartyB' => $business_shortcode,
            'PhoneNumber' => $phone_number,
            'CallBackURL' => $callback_url,
            'AccountReference' => $order_number,
            'TransactionDesc' => 'Payment for Order ' . $order_number
        ];
        
        $ch = curl_init($stk_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($stk_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $stk_response = curl_exec($ch);
        curl_close($ch);
        
        $stk_result = json_decode($stk_response, true);
        
        if (isset($stk_result['CheckoutRequestID'])) {
            // Update order with checkout request ID
            $update_query = "UPDATE orders SET checkout_request_id = :checkout_request_id WHERE id = :order_id";
            $stmt = $db->prepare($update_query);
            $stmt->bindParam(':checkout_request_id', $stk_result['CheckoutRequestID']);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->execute();

            // Create payment transaction record
            $payment_query = "INSERT INTO payment_transactions (order_id, checkout_request_id, merchant_request_id, amount, phone_number, status) 
                             VALUES (:order_id, :checkout_request_id, :merchant_request_id, :amount, :phone_number, 'pending')";
            
            $stmt = $db->prepare($payment_query);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':checkout_request_id', $stk_result['CheckoutRequestID']);
            $stmt->bindParam(':merchant_request_id', $stk_result['MerchantRequestID']);
            $stmt->bindParam(':amount', $cart_total);
            $stmt->bindParam(':phone_number', $phone_number);
            $stmt->execute();

            $db->commit();

            echo json_encode([
                'success' => true,
                'message' => 'Payment initiated successfully',
                'checkout_request_id' => $stk_result['CheckoutRequestID'],
                'order_id' => $order_id,
                'order_number' => $order_number
            ]);
        } else {
            throw new Exception($stk_result['errorMessage'] ?? 'Failed to initiate M-Pesa payment');
        }

    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }

} catch (Exception $e) {
    error_log('Payment initiation error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Payment initiation failed: ' . $e->getMessage()
    ]);
}
?>