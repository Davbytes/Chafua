<?php
// ajax/process_payment.php
header('Content-Type: application/json');
session_start();

require_once '../config/database.php';
require_once '../classes/Auth.php';
require_once '../classes/Order.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$order = new Order($db);

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$current_user = $auth->getCurrentUser();
$input = json_decode(file_get_contents('php://input'), true);

// Validate required fields
if (!isset($input['payment_method']) || !isset($input['pickup_time'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

$payment_method = $input['payment_method'];
$pickup_time = $input['pickup_time'];
$special_instructions = $input['special_instructions'] ?? '';

// Validate payment method
if (!in_array($payment_method, ['balance', 'mpesa'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid payment method']);
    exit();
}

// If M-Pesa, validate phone number
if ($payment_method === 'mpesa') {
    if (!isset($input['phone_number']) || empty($input['phone_number'])) {
        echo json_encode(['success' => false, 'message' => 'Phone number is required for M-Pesa']);
        exit();
    }
    
    $phone_number = $input['phone_number'];
    
    // Format phone number
    $phone_number = preg_replace('/[^0-9]/', '', $phone_number);
    if (strlen($phone_number) === 10 && substr($phone_number, 0, 1) === '0') {
        $phone_number = '254' . substr($phone_number, 1);
    } elseif (strlen($phone_number) === 9) {
        $phone_number = '254' . $phone_number;
    }
    
    if (strlen($phone_number) !== 12 || substr($phone_number, 0, 3) !== '254') {
        echo json_encode(['success' => false, 'message' => 'Invalid phone number format']);
        exit();
    }
}

// Get cart total
$cart_query = "SELECT SUM(ci.quantity * COALESCE(ma.special_price, m.price)) as total
               FROM cart_items ci
               JOIN meals m ON ci.meal_id = m.id
               LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
               WHERE ci.user_id = :user_id";

$stmt = $db->prepare($cart_query);
$stmt->bindParam(':user_id', $current_user['id']);
$stmt->execute();
$cart_total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

if (!$cart_total || $cart_total <= 0) {
    echo json_encode(['success' => false, 'message' => 'Cart is empty']);
    exit();
}

try {
    if ($payment_method === 'balance') {
        // Process balance payment immediately
        $result = $order->createFromCart(
            $current_user['id'], 
            $pickup_time, 
            'balance', 
            $special_instructions
        );
        
        if ($result['success']) {
            echo json_encode([
                'success' => true,
                'order_id' => $result['order_id'],
                'order_number' => $result['order_number'],
                'message' => 'Payment successful'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => $result['message']]);
        }
        
    } elseif ($payment_method === 'mpesa') {
        // For M-Pesa, create order first with pending status
        $result = $order->createFromCart(
            $current_user['id'], 
            $pickup_time, 
            'mpesa', 
            $special_instructions
        );
        
        if (!$result['success']) {
            echo json_encode(['success' => false, 'message' => $result['message']]);
            exit();
        }
        
        // Initiate M-Pesa STK Push
        $mpesa_result = initiateMpesaPayment($db, $current_user['id'], $result['order_id'], $phone_number, $cart_total);
        
        if ($mpesa_result['success']) {
            echo json_encode([
                'success' => true,
                'order_id' => $result['order_id'],
                'order_number' => $result['order_number'],
                'checkout_request_id' => $mpesa_result['checkout_request_id'],
                'message' => 'M-Pesa payment initiated'
            ]);
        } else {
            // Cancel the order if M-Pesa initiation failed
            $cancel_query = "UPDATE orders SET status = 'cancelled' WHERE id = :order_id";
            $stmt = $db->prepare($cancel_query);
            $stmt->bindParam(':order_id', $result['order_id']);
            $stmt->execute();
            
            echo json_encode(['success' => false, 'message' => $mpesa_result['message']]);
        }
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Payment processing failed']);
}

function initiateMpesaPayment($db, $user_id, $order_id, $phone_number, $amount) {
    // M-Pesa API credentials (use environment variables in production)
    $consumer_key = '9FMXAygwQ0bDQHbFBZhoRTXCPNNH1LlgS0MGdhlpdAnKS4Vm';
    $consumer_secret = 'c9sjxSG0tvwGw8ealvcGG1jBV8NvJH2BonZR190axHLJdLcdTBRQvvQaS3cqzCUS';
    $business_short_code = '174379'; // Sandbox shortcode
    $passkey = 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919';
    $callback_url = 'https://yourdomain.com/ajax/mpesa_callback.php';
    $base_url = 'https://sandbox.safaricom.co.ke'; // Use production URL for live
    
    try {
        // Get access token
        $access_token = getMpesaAccessToken($consumer_key, $consumer_secret, $base_url);
        
        if (!$access_token) {
            return ['success' => false, 'message' => 'Failed to get M-Pesa access token'];
        }
        
        // Prepare STK Push request
        $timestamp = date('YmdHis');
        $password = base64_encode($business_short_code . $passkey . $timestamp);
        
        $stk_push_data = [
            'BusinessShortCode' => $business_short_code,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => (int)$amount,
            'PartyA' => $phone_number,
            'PartyB' => $business_short_code,
            'PhoneNumber' => $phone_number,
            'CallBackURL' => $callback_url,
            'AccountReference' => 'Order_' . $order_id,
            'TransactionDesc' => 'University Cafeteria Payment'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $base_url . '/mpesa/stkpush/v1/processrequest');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($stk_push_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code !== 200) {
            return ['success' => false, 'message' => 'M-Pesa API request failed'];
        }
        
        $result = json_decode($response, true);
        
        if (isset($result['ResponseCode']) && $result['ResponseCode'] === '0') {
            // Save M-Pesa transaction record
            $mpesa_query = "INSERT INTO mpesa_transactions 
                           (user_id, order_id, merchant_request_id, checkout_request_id, phone_number, amount, status)
                           VALUES (:user_id, :order_id, :merchant_request_id, :checkout_request_id, :phone_number, :amount, 'pending')";
            
            $stmt = $db->prepare($mpesa_query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':order_id', $order_id);
            $stmt->bindParam(':merchant_request_id', $result['MerchantRequestID']);
            $stmt->bindParam(':checkout_request_id', $result['CheckoutRequestID']);
            $stmt->bindParam(':phone_number', $phone_number);
            $stmt->bindParam(':amount', $amount);
            $stmt->execute();
            
            return [
                'success' => true,
                'checkout_request_id' => $result['CheckoutRequestID'],
                'merchant_request_id' => $result['MerchantRequestID']
            ];
        } else {
            return ['success' => false, 'message' => $result['ResponseDescription'] ?? 'M-Pesa request failed'];
        }
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'M-Pesa integration error'];
    }
}

function getMpesaAccessToken($consumer_key, $consumer_secret, $base_url) {
    $credentials = base64_encode($consumer_key . ':' . $consumer_secret);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $base_url . '/oauth/v1/generate?grant_type=client_credentials');
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . $credentials]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200) {
        $result = json_decode($response, true);
        return $result['access_token'] ?? null;
    }
    
    return null;
}
?>