<?php
/**
 * M-Pesa Callback Handler - FIXED VERSION
 * This file should be accessible at the URL you specified in your callback_url
 * Example: https://yourdomain.com/mpesa_callback.php
 */

// Enable error logging
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'mpesa_callback_errors.log');

// Include your database connection and required classes
require_once 'config/database.php';
require_once 'classes/MpesaIntegration.php';

// Log all incoming requests for debugging
$callback_data = file_get_contents('php://input');
file_put_contents('mpesa_callbacks.log', date('Y-m-d H:i:s') . " - Received: " . $callback_data . "\n", FILE_APPEND);

try {
    // Parse the callback data
    $data = json_decode($callback_data, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON received: ' . json_last_error_msg());
    }
    
    // Create database connection
    $database = new Database();
    $pdo = $database->getConnection();
    
    // M-Pesa configuration - FIXED ARRAY SYNTAX
    $mpesa_config = [
        'consumer_key' => '9FMXAygwQ0bDQHbFBZhoRTXCPNNH1LlgS0MGdhlpdAnKS4Vm',
        'consumer_secret' => 'c9sjxSG0tvwGw8ealvcGG1jBV8NvJH2BonZR190axHLJdLcdTBRQvvQaS3cqzCUS',
        'business_shortcode' => '174379',
        'passkey' => 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919',
        'callback_url' => 'https://yourdomain.com/mpesa_callback.php',
        'environment' => 'sandbox'
    ];
    
    // Process the callback
    $mpesa = new MpesaIntegration($mpesa_config, $pdo);
    $result = $mpesa->handleCallback($data);
    
    // Log the result
    file_put_contents('mpesa_callbacks.log', 
        date('Y-m-d H:i:s') . " - Processing result: " . json_encode($result) . "\n", 
        FILE_APPEND
    );
    
    // Return success response to M-Pesa
    http_response_code(200);
    header('Content-Type: application/json');
    echo json_encode([
        'ResultCode' => 0, 
        'ResultDesc' => 'Callback received successfully'
    ]);
    
} catch (Exception $e) {
    // Log the error
    error_log('M-Pesa callback error: ' . $e->getMessage());
    file_put_contents('mpesa_callbacks.log', 
        date('Y-m-d H:i:s') . " - ERROR: " . $e->getMessage() . "\n", 
        FILE_APPEND
    );
    
    // Still return success to prevent M-Pesa from retrying
    http_response_code(200);
    header('Content-Type: application/json');
    echo json_encode([
        'ResultCode' => 1, 
        'ResultDesc' => 'Callback processing failed'
    ]);
}

// Ensure the script ends cleanly
exit();
?>