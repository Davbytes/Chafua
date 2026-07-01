<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment - University Cafeteria</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .payment-card {
            transition: transform 0.2s, box-shadow 0.2s;
            cursor: pointer;
            border: 2px solid transparent;
        }
        .payment-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .payment-card.selected {
            border-color: #0d6efd;
            background-color: rgba(13, 110, 253, 0.1);
        }
        .payment-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
        }
        .mpesa-green { color: #00A651; }
        .balance-blue { color: #0d6efd; }
        .order-summary {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
        }
        .spinner-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }
    </style>
</head>
<body>
    <?php
    session_start();
    require_once 'config/database.php';
    require_once 'classes/Auth.php';

    $database = new Database();
    $db = $database->getConnection();
    $auth = new Auth($db);

    // Require login
    $auth->requireLogin();
    $current_user = $auth->getCurrentUser();

    // Get cart items and calculate total
    $cart_query = "SELECT ci.*, m.name, m.description, m.image_url,
                          COALESCE(ma.special_price, m.price) as price
                   FROM cart_items ci
                   JOIN meals m ON ci.meal_id = m.id
                   LEFT JOIN meal_availability ma ON m.id = ma.meal_id AND ma.available_date = CURDATE()
                   WHERE ci.user_id = :user_id";

    $stmt = $db->prepare($cart_query);
    $stmt->bindParam(':user_id', $current_user['id']);
    $stmt->execute();
    $cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($cart_items)) {
        header('Location: menu.php');
        exit();
    }

    $total_amount = 0;
    foreach ($cart_items as $item) {
        $total_amount += $item['quantity'] * $item['price'];
    }
    ?>

    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-utensils"></i> University Cafeteria
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    Welcome, <?php echo htmlspecialchars($current_user['first_name']); ?>
                    (Balance: ksh<?php echo number_format($current_user['account_balance'], 2); ?>)
                </span>
                <a class="nav-link" href="cart.php">
                    <i class="fas fa-shopping-cart"></i> Cart
                </a>
                <a class="nav-link" href="orders.php">Orders</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <!-- Order Summary -->
            <div class="col-md-5">
                <div class="order-summary">
                    <h4 class="mb-3">
                        <i class="fas fa-receipt"></i> Order Summary
                    </h4>
                    
                    <?php foreach ($cart_items as $item): ?>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                <br>
                                <small class="text-muted">Qty: <?php echo $item['quantity']; ?> × ksh<?php echo number_format($item['price'], 2); ?></small>
                            </div>
                            <span class="fw-bold">ksh<?php echo number_format($item['quantity'] * $item['price'], 2); ?></span>
                        </div>
                        <hr>
                    <?php endforeach; ?>
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <h5>Total Amount:</h5>
                        <h5 class="text-primary">ksh<?php echo number_format($total_amount, 2); ?></h5>
                    </div>
                </div>

                <!-- Pickup Time Selection -->
                <div class="card mt-4">
                    <div class="card-body">
                        <h5 class="card-title">
                            <i class="fas fa-clock"></i> Pickup Time
                        </h5>
                        <select id="pickup_time" class="form-select" required>
                            <option value="">Select pickup time</option>
                            <?php
                            // Generate pickup time options (next 4 hours in 30-minute intervals)
                            for ($i = 0; $i < 8; $i++) {
                                $time = date('Y-m-d H:i:s', strtotime('+' . ($i * 30 + 30) . ' minutes'));
                                $display_time = date('g:i A', strtotime($time));
                                echo "<option value=\"$time\">$display_time</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>

                <!-- Special Instructions -->
                <div class="card mt-3">
                    <div class="card-body">
                        <h6 class="card-title">
                            <i class="fas fa-sticky-note"></i> Special Instructions
                        </h6>
                        <textarea id="special_instructions" class="form-control" rows="3" 
                                  placeholder="Any special requests or dietary requirements..."></textarea>
                    </div>
                </div>
            </div>

            <!-- Payment Methods -->
            <div class="col-md-7">
                <h4 class="mb-4">
                    <i class="fas fa-credit-card"></i> Choose Payment Method
                </h4>

                <div class="row">
                    <!-- Account Balance Payment -->
                    <div class="col-md-6 mb-3">
                        <div class="card payment-card h-100" data-payment="balance" onclick="selectPayment('balance')">
                            <div class="card-body text-center">
                                <i class="fas fa-wallet payment-icon balance-blue"></i>
                                <h5>Account Balance</h5>
                                <p class="text-muted">Pay using your account balance</p>
                                <div class="mt-3">
                                    <strong>Available: ksh<?php echo number_format($current_user['account_balance'], 2); ?></strong>
                                    <?php if ($current_user['account_balance'] < $total_amount): ?>
                                        <br><small class="text-danger">Insufficient balance</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- M-Pesa Payment -->
                    <div class="col-md-6 mb-3">
                        <div class="card payment-card h-100" data-payment="mpesa" onclick="selectPayment('mpesa')">
                            <div class="card-body text-center">
                                <i class="fas fa-mobile-alt payment-icon mpesa-green"></i>
                                <h5>M-Pesa</h5>
                                <p class="text-muted">Pay via M-Pesa STK Push</p>
                                <div class="mt-3">
                                    <strong>Quick & Secure</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- M-Pesa Phone Number Input (Hidden by default) -->
                <div id="mpesa-details" class="card mt-3" style="display: none;">
                    <div class="card-body">
                        <h6 class="card-title">
                            <i class="fas fa-mobile-alt"></i> M-Pesa Details
                        </h6>
                        <div class="mb-3">
                            <label for="mpesa_phone" class="form-label">Phone Number</label>
                            <input type="tel" id="mpesa_phone" class="form-control" 
                                   placeholder="254XXXXXXXXX" value="<?php echo str_replace('+', '', $current_user['phone'] ?? ''); ?>">
                            <small class="text-muted">Enter phone number in format: 254XXXXXXXXX</small>
                        </div>
                    </div>
                </div>

                <!-- Payment Button -->
                <div class="d-grid gap-2 mt-4">
                    <button id="process-payment" class="btn btn-primary btn-lg" disabled>
                        <i class="fas fa-lock"></i> Process Payment - ksh<?php echo number_format($total_amount, 2); ?>
                    </button>
                    <a href="cart.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Cart
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div class="spinner-overlay" id="loading-overlay">
        <div class="text-center text-white">
            <div class="spinner-border" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <div class="mt-3">
                <h5>Processing Payment...</h5>
                <p id="loading-message">Please wait while we process your payment</p>
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <div class="modal fade" id="successModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-check-circle"></i> Payment Successful
                    </h5>
                </div>
                <div class="modal-body text-center">
                    <div class="mb-3">
                        <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                    </div>
                    <h4>Order Placed Successfully!</h4>
                    <p id="order-number" class="lead"></p>
                    <p>You will receive a confirmation shortly.</p>
                </div>
                <div class="modal-footer">
                    <a href="orders.php" class="btn btn-primary">View Orders</a>
                    <a href="menu.php" class="btn btn-outline-secondary">Continue Shopping</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let selectedPayment = null;
        const totalAmount = <?php echo $total_amount; ?>;
        const userBalance = <?php echo $current_user['account_balance']; ?>;

        function selectPayment(method) {
            // Remove previous selection
            document.querySelectorAll('.payment-card').forEach(card => {
                card.classList.remove('selected');
            });

            // Add selection to clicked card
            document.querySelector(`[data-payment="${method}"]`).classList.add('selected');
            selectedPayment = method;

            // Show/hide M-Pesa details
            const mpesaDetails = document.getElementById('mpesa-details');
            if (method === 'mpesa') {
                mpesaDetails.style.display = 'block';
            } else {
                mpesaDetails.style.display = 'none';
            }

            // Enable/disable payment button
            const paymentBtn = document.getElementById('process-payment');
            const canPay = (method === 'balance' && userBalance >= totalAmount) || method === 'mpesa';
            
            paymentBtn.disabled = !canPay;
            
            if (method === 'balance' && userBalance < totalAmount) {
                paymentBtn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Insufficient Balance';
                paymentBtn.classList.add('btn-danger');
                paymentBtn.classList.remove('btn-primary');
            } else {
                paymentBtn.innerHTML = `<i class="fas fa-lock"></i> Process Payment - $${totalAmount.toFixed(2)}`;
                paymentBtn.classList.add('btn-primary');
                paymentBtn.classList.remove('btn-danger');
            }
        }

        document.getElementById('process-payment').addEventListener('click', function() {
            if (!selectedPayment) {
                showToast('Please select a payment method', 'error');
                return;
            }

            const pickupTime = document.getElementById('pickup_time').value;
            if (!pickupTime) {
                showToast('Please select a pickup time', 'error');
                return;
            }

            if (selectedPayment === 'mpesa') {
                const phone = document.getElementById('mpesa_phone').value;
                if (!phone || phone.length < 12) {
                    showToast('Please enter a valid phone number', 'error');
                    return;
                }
            }

            processPayment();
        });

        function processPayment() {
            const loadingOverlay = document.getElementById('loading-overlay');
            const loadingMessage = document.getElementById('loading-message');
            
            loadingOverlay.style.display = 'flex';

            const paymentData = {
                payment_method: selectedPayment,
                pickup_time: document.getElementById('pickup_time').value,
                special_instructions: document.getElementById('special_instructions').value
            };

            if (selectedPayment === 'mpesa') {
                paymentData.phone_number = document.getElementById('mpesa_phone').value;
                loadingMessage.textContent = 'Initiating M-Pesa payment. Please check your phone...';
            } else {
                loadingMessage.textContent = 'Processing payment from your account balance...';
            }

            fetch('ajax/process_payment.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(paymentData)
            })
            .then(response => response.json())
            .then(data => {
                loadingOverlay.style.display = 'none';
                
                if (data.success) {
                    if (selectedPayment === 'mpesa' && data.checkout_request_id) {
                        // For M-Pesa, start polling for status
                        pollMpesaStatus(data.checkout_request_id, data.order_id);
                    } else {
                        // For balance payment, show success immediately
                        showSuccess(data.order_number);
                    }
                } else {
                    showToast(data.message || 'Payment failed', 'error');
                }
            })
            .catch(error => {
                loadingOverlay.style.display = 'none';
                showToast('An error occurred. Please try again.', 'error');
                console.error('Error:', error);
            });
        }

        function pollMpesaStatus(checkoutRequestId, orderId) {
            const loadingMessage = document.getElementById('loading-message');
            loadingMessage.textContent = 'Waiting for M-Pesa confirmation...';
            
            let attempts = 0;
            const maxAttempts = 30; // 30 attempts = 2.5 minutes
            
            const pollInterval = setInterval(() => {
                attempts++;
                
                fetch('ajax/check_mpesa_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        checkout_request_id: checkoutRequestId,
                        order_id: orderId
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        clearInterval(pollInterval);
                        document.getElementById('loading-overlay').style.display = 'none';
                        showSuccess(data.order_number);
                    } else if (data.status === 'failed') {
                        clearInterval(pollInterval);
                        document.getElementById('loading-overlay').style.display = 'none';
                        showToast('M-Pesa payment failed: ' + data.message, 'error');
                    } else if (attempts >= maxAttempts) {
                        clearInterval(pollInterval);
                        document.getElementById('loading-overlay').style.display = 'none';
                        showToast('Payment timeout. Please check your order status.', 'warning');
                    }
                })
                .catch(error => {
                    console.error('Polling error:', error);
                    if (attempts >= maxAttempts) {
                        clearInterval(pollInterval);
                        document.getElementById('loading-overlay').style.display = 'none';
                        showToast('Unable to verify payment status. Please check your orders.', 'warning');
                    }
                });
            }, 5000); // Poll every 5 seconds
        }

        function showSuccess(orderNumber) {
            document.getElementById('order-number').textContent = `Order #${orderNumber}`;
            const successModal = new bootstrap.Modal(document.getElementById('successModal'));
            successModal.show();
        }

        function showToast(message, type) {
            const toast = document.createElement('div');
            toast.className = `alert alert-${type === 'success' ? 'success' : type === 'error' ? 'danger' : 'warning'} position-fixed`;
            toast.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
            toast.innerHTML = `
                ${message}
                <button type="button" class="btn-close" onclick="this.parentElement.remove()"></button>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                if (toast.parentElement) {
                    toast.remove();
                }
            }, 5000);
        }
    </script>
</body>
</html>