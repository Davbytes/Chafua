<?php
// classes/MpesaPayment.php
class MpesaPayment {
    private $conn;
    private $consumer_key;
    private $consumer_secret;
    private $shortcode;
    private $passkey;
    private $callback_url;
    private $sandbox_url;
    private $production_url;
    private $is_sandbox;
    
    public function __construct($db) {
        $this->conn = $db;
        
        // M-Pesa Configuration - Replace with your actual credentials
        $consumer_key = '9FMXAygwQ0bDQHbFBZhoRTXCPNNH1LlgS0MGdhlpdAnKS4Vm';
         $consumer_secret = 'c9sjxSG0tvwGw8ealvcGG1jBV8NvJH2BonZR190axHLJdLcdTBRQvvQaS3cqzCUS';
    $business_short_code = '174379'; // Sandbox shortcode
    $passkey = 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919';
        $this->is_sandbox = true; // Set to false for production
        
        // URLs
        $this->sandbox_url = 'https://sandbox.safaricom.co.ke';
        $this->production_url = 'https://api.safaricom.co.ke';
        $this->callback_url = 'https://yourdomain.com/mpesa/mpesa_callback.php';
    }
    
    // Get OAuth token
    private function getAccessToken() {
        $url = ($this->is_sandbox ? $this->sandbox_url : $this->production_url) . '/oauth/v1/generate?grant_type=client_credentials';
        
        $credentials = base64_encode($this->consumer_key . ':' . $this->consumer_secret);
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Authorization: Basic ' . $credentials,
            'Content-Type: application/json'
        ]);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($curl);
        $error = curl_error($curl);
        curl_close($curl);
        
        if ($error) {
            return ['success' => false, 'message' => 'cURL Error: ' . $error];
        }
        
        $result = json_decode($response, true);
        
        if (isset($result['access_token'])) {
            return ['success' => true, 'token' => $result['access_token']];
        }
        
        return ['success' => false, 'message' => 'Failed to get access token'];
    }
    
    // Initiate STK Push
    public function initiateSTKPush($phone_number, $amount, $account_reference, $transaction_desc, $user_id, $order_id = null) {
        // Get access token
        $token_result = $this->getAccessToken();
        if (!$token_result['success']) {
            return $token_result;
        }
        
        // Format phone number (remove + and ensure it starts with 254)
        $phone_number = preg_replace('/^\+/', '', $phone_number);
        if (substr($phone_number, 0, 1) === '0') {
            $phone_number = '254' . substr($phone_number, 1);
        }
        if (!preg_match('/^254\d{9}$/', $phone_number)) {
            return ['success' => false, 'message' => 'Invalid phone number format'];
        }
        
        // Generate password
        $timestamp = date('YmdHis');
        $password = base64_encode($this->shortcode . $this->passkey . $timestamp);
        
        $url = ($this->is_sandbox ? $this->sandbox_url : $this->production_url) . '/mpesa/stkpush/v1/processrequest';
        
        $curl_post_data = [
            'BusinessShortCode' => $this->shortcode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => $amount,
            'PartyA' => $phone_number,
            'PartyB' => $this->shortcode,
            'PhoneNumber' => $phone_number,
            'CallBackURL' => $this->callback_url,
            'AccountReference' => $account_reference,
            'TransactionDesc' => $transaction_desc
        ];
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token_result['token'],
            'Content-Type: application/json'
        ]);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($curl_post_data));
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($curl);
        $error = curl_error($curl);
        curl_close($curl);
        
        if ($error) {
            return ['success' => false, 'message' => 'cURL Error: ' . $error];
        }
        
        $result = json_decode($response, true);
        
        // Store transaction record
        if (isset($result['CheckoutRequestID'])) {
            $this->saveMpesaTransaction(
                $user_id,
                $order_id,
                $result['MerchantRequestID'] ?? null,
                $result['CheckoutRequestID'],
                $phone_number,
                $amount,
                'payment',
                json_encode($result)
            );
            
            return [
                'success' => true,
                'message' => 'STK Push sent successfully',
                'checkout_request_id' => $result['CheckoutRequestID'],
                'merchant_request_id' => $result['MerchantRequestID'] ?? null
            ];
        }
        
        return [
            'success' => false, 
            'message' => $result['errorMessage'] ?? 'STK Push failed',
            'response' => $result
        ];
    }
    
    // Save M-Pesa transaction
    private function saveMpesaTransaction($user_id, $order_id, $merchant_request_id, $checkout_request_id, $phone_number, $amount, $transaction_type, $raw_response) {
        $query = "INSERT INTO mpesa_transactions (user_id, order_id, merchant_request_id, checkout_request_id, 
                                                 phone_number, amount, transaction_type, raw_response, status)
                  VALUES (:user_id, :order_id, :merchant_request_id, :checkout_request_id, 
                         :phone_number, :amount, :transaction_type, :raw_response, 'pending')";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':order_id', $order_id);
        $stmt->bindParam(':merchant_request_id', $merchant_request_id);
        $stmt->bindParam(':checkout_request_id', $checkout_request_id);
        $stmt->bindParam(':phone_number', $phone_number);
        $stmt->bindParam(':amount', $amount);
        $stmt->bindParam(':transaction_type', $transaction_type);
        $stmt->bindParam(':raw_response', $raw_response);
        
        return $stmt->execute();
    }
    
    // Process callback from M-Pesa
    public function processCallback($callback_data) {
        try {
            // Extract data from callback
            $result_code = $callback_data['Body']['stkCallback']['ResultCode'] ?? null;
            $result_desc = $callback_data['Body']['stkCallback']['ResultDesc'] ?? null;
            $merchant_request_id = $callback_data['Body']['stkCallback']['MerchantRequestID'] ?? null;
            $checkout_request_id = $callback_data['Body']['stkCallback']['CheckoutRequestID'] ?? null;
            
            // Get transaction record
            $query = "SELECT * FROM mpesa_transactions WHERE checkout_request_id = :checkout_request_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':checkout_request_id', $checkout_request_id);
            $stmt->execute();
            $transaction = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$transaction) {
                return ['success' => false, 'message' => 'Transaction not found'];
            }
            
            $this->conn->beginTransaction();
            
            // Process based on result code
            if ($result_code == 0) {
                // Success
                $mpesa_receipt = null;
                if (isset($callback_data['Body']['stkCallback']['CallbackMetadata']['Item'])) {
                    foreach ($callback_data['Body']['stkCallback']['CallbackMetadata']['Item'] as $item) {
                        if ($item['Name'] === 'MpesaReceiptNumber') {
                            $mpesa_receipt = $item['Value'];
                            break;
                        }
                    }
                }
                
                // Update M-Pesa transaction
                $update_query = "UPDATE mpesa_transactions 
                                SET status = 'success', result_code = :result_code, result_desc = :result_desc,
                                    mpesa_receipt_number = :receipt, raw_response = :raw_response
                                WHERE checkout_request_id = :checkout_request_id";
                
                $stmt = $this->conn->prepare($update_query);
                $stmt->bindParam(':result_code', $result_code);
                $stmt->bindParam(':result_desc', $result_desc);
                $stmt->bindParam(':receipt', $mpesa_receipt);
                $stmt->bindParam(':raw_response', json_encode($callback_data));
                $stmt->bindParam(':checkout_request_id', $checkout_request_id);
                $stmt->execute();
                
                // Update order if exists
                if ($transaction['order_id']) {
                    $order_update = "UPDATE orders 
                                    SET payment_status = 'paid', payment_reference = :receipt, status = 'confirmed'
                                    WHERE id = :order_id";
                    $stmt = $this->conn->prepare($order_update);
                    $stmt->bindParam(':receipt', $mpesa_receipt);
                    $stmt->bindParam(':order_id', $transaction['order_id']);
                    $stmt->execute();
                    
                    // Add to order status history
                    $history_query = "INSERT INTO order_status_history (order_id, status, notes)
                                     VALUES (:order_id, 'confirmed', 'Payment confirmed via M-Pesa')";
                    $stmt = $this->conn->prepare($history_query);
                    $stmt->bindParam(':order_id', $transaction['order_id']);
                    $stmt->execute();
                }
                
                // Update user balance if it's a deposit
                if ($transaction['transaction_type'] === 'deposit') {
                    $balance_query = "UPDATE users SET account_balance = account_balance + :amount WHERE id = :user_id";
                    $stmt = $this->conn->prepare($balance_query);
                    $stmt->bindParam(':amount', $transaction['amount']);
                    $stmt->bindParam(':user_id', $transaction['user_id']);
                    $stmt->execute();
                }
                
                // Log payment transaction
                $payment_query = "INSERT INTO payment_transactions (user_id, order_id, transaction_type, amount, 
                                                                   payment_method, reference_number, status, 
                                                                   mpesa_receipt, notes)
                                 VALUES (:user_id, :order_id, :transaction_type, :amount, 'mpesa', :reference, 
                                        'completed', :receipt, 'M-Pesa payment processed')";
                
                $stmt = $this->conn->prepare($payment_query);
                $stmt->bindParam(':user_id', $transaction['user_id']);
                $stmt->bindParam(':order_id', $transaction['order_id']);
                $stmt->bindParam(':transaction_type', $transaction['transaction_type']);
                $stmt->bindParam(':amount', $transaction['amount']);
                $stmt->bindParam(':reference', $mpesa_receipt);
                $stmt->bindParam(':receipt', $mpesa_receipt);
                $stmt->execute();
                
            } else {
                // Failed
                $update_query = "UPDATE mpesa_transactions 
                                SET status = 'failed', result_code = :result_code, result_desc = :result_desc,
                                    raw_response = :raw_response
                                WHERE checkout_request_id = :checkout_request_id";
                
                $stmt = $this->conn->prepare($update_query);
                $stmt->bindParam(':result_code', $result_code);
                $stmt->bindParam(':result_desc', $result_desc);
                $stmt->bindParam(':raw_response', json_encode($callback_data));
                $stmt->bindParam(':checkout_request_id', $checkout_request_id);
                $stmt->execute();
                
                // Update order status if exists
                if ($transaction['order_id']) {
                    $order_update = "UPDATE orders SET payment_status = 'failed' WHERE id = :order_id";
                    $stmt = $this->conn->prepare($order_update);
                    $stmt->bindParam(':order_id', $transaction['order_id']);
                    $stmt->execute();
                }
            }
            
            $this->conn->commit();
            return ['success' => true, 'message' => 'Callback processed successfully'];
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            return ['success' => false, 'message' => 'Failed to process callback: ' . $e->getMessage()];
        }
    }
    
    // Query transaction status
    public function queryTransactionStatus($checkout_request_id) {
        $token_result = $this->getAccessToken();
        if (!$token_result['success']) {
            return $token_result;
        }
        
        $timestamp = date('YmdHis');
        $password = base64_encode($this->shortcode . $this->passkey . $timestamp);
        
        $url = ($this->is_sandbox ? $this->sandbox_url : $this->production_url) . '/mpesa/stkpushquery/v1/query';
        
        $curl_post_data = [
            'BusinessShortCode' => $this->shortcode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkout_request_id
        ];
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token_result['token'],
            'Content-Type: application/json'
        ]);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($curl_post_data));
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($curl);
        curl_close($curl);
        
        return json_decode($response, true);
    }
    
    // Get user's M-Pesa transactions
    public function getUserTransactions($user_id, $limit = 20) {
        $query = "SELECT mt.*, o.order_number 
                  FROM mpesa_transactions mt
                  LEFT JOIN orders o ON mt.order_id = o.id
                  WHERE mt.user_id = :user_id
                  ORDER BY mt.created_at DESC
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}