<?php
require_once 'config/database.php';
require_once 'classes/Auth.php';
require_once 'classes/Cart.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$cart = new Cart($db);

// Require login
$auth->requireLogin();
$current_user = $auth->getCurrentUser();

// Get cart items
$cart_items = $cart->getCartItems($current_user['id']);
$cart_total = $cart->getCartTotal($current_user['id']);
$cart_count = $cart->getCartCount($current_user['id']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Cart - University Cafeteria</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .cart-item {
            transition: all 0.3s ease;
        }
        .cart-item:hover {
            background-color: #f8f9fa;
        }
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .quantity-controls button {
            width: 30px;
            height: 30px;
            border-radius: 50%;
        }
        .item-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
        }
        .cart-summary {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 15px;
        }
        .empty-cart {
            text-align: center;
            padding: 60px 20px;
        }
        .empty-cart i {
            font-size: 4rem;
            color: #6c757d;
            margin-bottom: 20px;
        }
        .proceed-payment-button {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            transition: all 0.3s ease;
        }
        .proceed-payment-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(40, 167, 69, 0.3);
        }
        .unavailable-item {
            opacity: 0.6;
            background-color: #fff3cd;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-utensils"></i> University Cafeteria
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="menu.php">Menu</a>
                <span class="navbar-text me-3">
                    Welcome, <?php echo htmlspecialchars($current_user['first_name']); ?>
                </span>
                <a class="nav-link active" href="cart.php">
                    <i class="fas fa-shopping-cart"></i> Cart (<?php echo $cart_count; ?>)
                </a>
                <a class="nav-link" href="orders.php">Orders</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-md-8">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="fas fa-shopping-cart text-primary"></i> My Cart</h2>
                    <a href="menu.php" class="btn btn-outline-primary">
                        <i class="fas fa-arrow-left"></i> Continue Shopping
                    </a>
                </div>

                <?php if (empty($cart_items)): ?>
                    <div class="empty-cart">
                        <i class="fas fa-shopping-cart"></i>
                        <h4>Your cart is empty</h4>
                        <p class="text-muted">Add some delicious meals from our menu!</p>
                        <a href="menu.php" class="btn btn-primary btn-lg">
                            <i class="fas fa-utensils"></i> Browse Menu
                        </a>
                    </div>
                <?php else: ?>
                    <?php 
                    $has_unavailable_items = false;
                    foreach ($cart_items as $item): 
                        if (!$item['is_available']) {
                            $has_unavailable_items = true;
                        }
                    ?>
                        <div class="card mb-3 cart-item <?php echo !$item['is_available'] ? 'unavailable-item' : ''; ?>">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-2">
                                        <?php if ($item['image_url']): ?>
                                            <img src="<?php echo htmlspecialchars($item['image_url']); ?>" 
                                                 class="item-image" alt="<?php echo htmlspecialchars($item['name']); ?>">
                                        <?php else: ?>
                                            <div class="item-image bg-light d-flex align-items-center justify-content-center">
                                                <i class="fas fa-utensils text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-4">
                                        <h5 class="card-title mb-1"><?php echo htmlspecialchars($item['name']); ?></h5>
                                        <p class="card-text text-muted small mb-2"><?php echo htmlspecialchars($item['description']); ?></p>
                                        <?php if (!$item['is_available']): ?>
                                            <span class="badge bg-warning">
                                                <i class="fas fa-exclamation-triangle"></i> Currently Unavailable
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-2">
                                        <strong>Ksh<?php echo number_format($item['price'], 2); ?></strong>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="quantity-controls">
                                            <button class="btn btn-outline-secondary btn-sm" 
                                                    onclick="updateQuantity(<?php echo $item['id']; ?>, <?php echo $item['quantity'] - 1; ?>)">
                                                <i class="fas fa-minus"></i>
                                            </button>
                                            <span class="fw-bold"><?php echo $item['quantity']; ?></span>
                                            <button class="btn btn-outline-secondary btn-sm" 
                                                    onclick="updateQuantity(<?php echo $item['id']; ?>, <?php echo $item['quantity'] + 1; ?>)">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-1">
                                        <strong>Ksh<?php echo number_format($item['subtotal'], 2); ?></strong>
                                    </div>
                                    <div class="col-md-1">
                                        <button class="btn btn-outline-danger btn-sm" 
                                                onclick="removeItem(<?php echo $item['id']; ?>)"
                                                title="Remove item">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($has_unavailable_items): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Notice:</strong> Some items in your cart are currently unavailable. 
                            These items will be removed when you proceed to payment.
                        </div>
                    <?php endif; ?>

                    <div class="d-flex justify-content-between align-items-center mt-4">
                        <button class="btn btn-outline-danger" onclick="clearCart()">
                            <i class="fas fa-trash-alt"></i> Clear Cart
                        </button>
                        <div>
                            <button class="btn btn-outline-secondary me-2" onclick="location.reload()">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($cart_items)): ?>
            <div class="col-md-4">
                <div class="card cart-summary">
                    <div class="card-body">
                        <h4 class="card-title">
                            <i class="fas fa-receipt"></i> Order Summary
                        </h4>
                        <hr class="text-white">
                        
                        <div class="d-flex justify-content-between mb-2">
                            <span>Items:</span>
                            <span><?php echo $cart_count; ?></span>
                        </div>
                        
                        <div class="d-flex justify-content-between mb-3">
                            <span>Subtotal:</span>
                            <span>Ksh<?php echo number_format($cart_total, 2); ?></span>
                        </div>
                        
                        <hr class="text-white">
                        
                        <div class="d-flex justify-content-between mb-4">
                            <strong>Total:</strong>
                            <strong class="fs-4">Ksh<?php echo number_format($cart_total, 2); ?></strong>
                        </div>
                        
                        <button class="btn btn-light btn-lg w-100 proceed-payment-button" onclick="proceedToPayment()">
                            <i class="fas fa-credit-card me-2"></i> 
                            Proceed to Payment
                        </button>
                        
                        <small class="text-light mt-3 d-block text-center">
                            <i class="fas fa-info-circle me-1"></i>
                            You'll be redirected to secure payment
                        </small>
                    </div>
                </div>

                <!-- Payment info -->
                <div class="card mt-3">
                    <div class="card-body">
                        <h6 class="card-title"><i class="fas fa-info-circle text-primary me-2"></i>What happens next?</h6>
                        <ul class="list-unstyled small">
                            <li><i class="fas fa-credit-card text-success me-2"></i>Secure payment processing</li>
                            <li><i class="fas fa-mobile-alt text-success me-2"></i>Pay via M-Pesa or other methods</li>
                            <li><i class="fas fa-check text-success me-2"></i>Order confirmation</li>
                            <li><i class="fas fa-utensils text-success me-2"></i>Food preparation begins</li>
                        </ul>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateQuantity(cartItemId, newQuantity) {
            if (newQuantity < 0) return;
            
            fetch('ajax/update_cart_item.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    cart_item_id: cartItemId,
                    quantity: newQuantity
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    showToast(data.message || 'Failed to update quantity', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred', 'error');
            });
        }
        
        function removeItem(cartItemId) {
            if (!confirm('Are you sure you want to remove this item from your cart?')) {
                return;
            }
            
            fetch('ajax/remove_cart_item.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    cart_item_id: cartItemId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Item removed from cart', 'success');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast(data.message || 'Failed to remove item', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred', 'error');
            });
        }
        
        function clearCart() {
            if (!confirm('Are you sure you want to clear your entire cart?')) {
                return;
            }
            
            fetch('ajax/clear_cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Cart cleared successfully', 'success');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast(data.message || 'Failed to clear cart', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred', 'error');
            });
        }
        
        function proceedToPayment() {
            // Check if cart has items
            if (<?php echo $cart_count; ?> === 0) {
                showToast('Your cart is empty', 'warning');
                return;
            }
            
            // Direct redirect to payment page
            window.location.href = 'payment.php';
        }
        
        function showToast(message, type) {
            const toast = document.createElement('div');
            toast.className = `alert alert-${type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'danger'} position-fixed`;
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