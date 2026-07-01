<?php
// orders.php
require_once 'config/database.php';
require_once 'classes/Auth.php';
require_once 'classes/Order.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$order = new Order($db);

// Require login
$auth->requireLogin();
$current_user = $auth->getCurrentUser();

// Get user orders
$orders = $order->getUserOrders($current_user['id']);

// Handle AJAX requests for order details
if (isset($_GET['action']) && $_GET['action'] === 'get_order_details' && isset($_GET['order_id'])) {
    header('Content-Type: application/json');
    $order_details = $order->getOrderDetails($_GET['order_id'], $current_user['id']);
    echo json_encode($order_details);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders - University Cafeteria</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .order-card {
            transition: transform 0.2s;
            border-left: 4px solid #dee2e6;
        }
        .order-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .order-card.status-pending { border-left-color: #ffc107; }
        .order-card.status-confirmed { border-left-color: #0dcaf0; }
        .order-card.status-preparing { border-left-color: #fd7e14; }
        .order-card.status-ready { border-left-color: #198754; }
        .order-card.status-completed { border-left-color: #20c997; }
        .order-card.status-cancelled { border-left-color: #dc3545; }
        
        .status-badge {
            font-size: 0.8em;
            padding: 0.4em 0.8em;
        }
        
        .order-timeline {
            position: relative;
            padding-left: 2rem;
        }
        
        .order-timeline::before {
            content: '';
            position: absolute;
            left: 0.5rem;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #dee2e6;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 1rem;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -0.625rem;
            top: 0.25rem;
            width: 0.75rem;
            height: 0.75rem;
            background: #fff;
            border: 2px solid #dee2e6;
            border-radius: 50%;
        }
        
        .timeline-item.active::before {
            background: #0d6efd;
            border-color: #0d6efd;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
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
                <span class="navbar-text me-3">
                    Welcome, <?php echo htmlspecialchars($current_user['first_name']); ?>
                    (Balance: ksh<?php echo number_format($current_user['account_balance'], 2); ?>)
                </span>
                <a class="nav-link" href="menu.php">Menu</a>
                <a class="nav-link" href="cart.php">
                    <i class="fas fa-shopping-cart"></i> Cart
                </a>
                <a class="nav-link active" href="orders.php">Orders</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="fas fa-receipt text-primary"></i> My Orders</h2>
                    <a href="menu.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> New Order
                    </a>
                </div>

                <?php if (empty($orders)): ?>
                    <div class="empty-state">
                        <i class="fas fa-receipt fa-4x mb-3"></i>
                        <h4>No Orders Yet</h4>
                        <p>You haven't placed any orders yet. Start by browsing our delicious menu!</p>
                        <a href="menu.php" class="btn btn-primary btn-lg">
                            <i class="fas fa-utensils"></i> Browse Menu
                        </a>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($orders as $order_item): ?>
                            <div class="col-lg-6 mb-4">
                                <div class="card order-card status-<?php echo $order_item['status']; ?>">
                                    <div class="card-header d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="mb-0">
                                                <i class="fas fa-hashtag"></i> 
                                                <?php echo htmlspecialchars($order_item['order_number']); ?>
                                            </h6>
                                            <small class="text-muted">
                                                <?php echo date('M j, Y g:i A', strtotime($order_item['created_at'])); ?>
                                            </small>
                                        </div>
                                        <span class="badge status-badge 
                                            <?php 
                                            switch($order_item['status']) {
                                                case 'pending': echo 'bg-warning text-dark'; break;
                                                case 'confirmed': echo 'bg-info'; break;
                                                case 'preparing': echo 'bg-warning'; break;
                                                case 'ready': echo 'bg-success'; break;
                                                case 'completed': echo 'bg-success'; break;
                                                case 'cancelled': echo 'bg-danger'; break;
                                                default: echo 'bg-secondary';
                                            }
                                            ?>">
                                            <?php echo ucfirst($order_item['status']); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-sm-6">
                                                <small class="text-muted">Total Amount</small>
                                                <div class="h5 text-primary">
                                                    ksh<?php echo number_format($order_item['total_amount'], 2); ?>
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <small class="text-muted">Items</small>
                                                <div><?php echo $order_item['item_count']; ?> item(s)</div>
                                            </div>
                                        </div>
                                        
                                        <div class="row mt-2">
                                            <div class="col-sm-6">
                                                <small class="text-muted">Payment</small>
                                                <div>
                                                    <i class="fas fa-<?php echo $order_item['payment_method'] === 'balance' ? 'wallet' : 'credit-card'; ?>"></i>
                                                    <?php echo ucfirst($order_item['payment_method']); ?>
                                                    <span class="badge badge-sm ms-1 
                                                        <?php echo $order_item['payment_status'] === 'paid' ? 'bg-success' : 'bg-warning'; ?>">
                                                        <?php echo ucfirst($order_item['payment_status']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                            
                                            <?php if ($order_item['pickup_time']): ?>
                                            <div class="col-sm-6">
                                                <small class="text-muted">Pickup Time</small>
                                                <div>
                                                    <i class="fas fa-clock"></i>
                                                    <?php echo date('g:i A', strtotime($order_item['pickup_time'])); ?>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if ($order_item['estimated_ready_time'] && in_array($order_item['status'], ['confirmed', 'preparing'])): ?>
                                        <div class="mt-2">
                                            <small class="text-muted">Estimated Ready Time</small>
                                            <div class="text-info">
                                                <i class="fas fa-hourglass-half"></i>
                                                <?php echo date('g:i A', strtotime($order_item['estimated_ready_time'])); ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($order_item['special_instructions']): ?>
                                        <div class="mt-2">
                                            <small class="text-muted">Special Instructions</small>
                                            <div class="small">
                                                <i class="fas fa-sticky-note"></i>
                                                <?php echo htmlspecialchars($order_item['special_instructions']); ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="card-footer">
                                        <button class="btn btn-outline-primary btn-sm" 
                                                onclick="viewOrderDetails(<?php echo $order_item['id']; ?>)">
                                            <i class="fas fa-eye"></i> View Details
                                        </button>
                                        
                                        <?php if ($order_item['status'] === 'pending' && $order_item['payment_status'] === 'pending'): ?>
                                        <button class="btn btn-outline-danger btn-sm ms-2" 
                                                onclick="cancelOrder(<?php echo $order_item['id']; ?>)">
                                            <i class="fas fa-times"></i> Cancel
                                        </button>
                                        <?php endif; ?>
                                        
                                        <?php if (in_array($order_item['status'], ['completed']) && $order_item['payment_status'] === 'paid'): ?>
                                        <button class="btn btn-outline-success btn-sm ms-2" 
                                                onclick="reorder(<?php echo $order_item['id']; ?>)">
                                            <i class="fas fa-redo"></i> Reorder
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Order Details Modal -->
    <div class="modal fade" id="orderDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Order Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="orderDetailsContent">
                    <div class="text-center">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewOrderDetails(orderId) {
            const modal = new bootstrap.Modal(document.getElementById('orderDetailsModal'));
            const content = document.getElementById('orderDetailsContent');
            
            // Show loading
            content.innerHTML = `
                <div class="text-center">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            `;
            
            modal.show();
            
            // Fetch order details
            fetch(`orders.php?action=get_order_details&order_id=${orderId}`)
                .then(response => response.json())
                .then(data => {
                    if (data) {
                        content.innerHTML = generateOrderDetailsHTML(data);
                    } else {
                        content.innerHTML = '<div class="alert alert-danger">Failed to load order details</div>';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    content.innerHTML = '<div class="alert alert-danger">Error loading order details</div>';
                });
        }
        
        function generateOrderDetailsHTML(order) {
    let itemsHTML = '';
    order.items.forEach(item => {
        itemsHTML += `
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                <div class="d-flex">
                    ${item.image_url ? 
                        `<img src="${item.image_url}" class="me-3" style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px;">` : 
                        `<div class="me-3 bg-light d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; border-radius: 8px;">
                            <i class="fas fa-utensils text-muted"></i>
                        </div>`
                    }
                    <div>
                        <h6 class="mb-0">${item.name}</h6>
                        ${item.description ? `<small class="text-muted d-block">${item.description}</small>` : ''}
                        <small class="text-muted">Qty: ${item.quantity} × ksh${parseFloat(item.unit_price).toFixed(2)}</small>
                    </div>
                </div>
                <div class="fw-bold">ksh${parseFloat(item.subtotal).toFixed(2)}</div>
            </div>
        `;
    });
    
    let statusTimelineHTML = '';
    if (order.status_history) {
        order.status_history.forEach((status, index) => {
            const isActive = index === order.status_history.length - 1;
            statusTimelineHTML += `
                <div class="timeline-item ${isActive ? 'active' : ''}">
                    <div class="d-flex justify-content-between">
                        <div>
                            <strong>${status.status.replace('_', ' ').toUpperCase()}</strong>
                            ${status.notes ? `<br><small class="text-muted">${status.notes}</small>` : ''}
                        </div>
                        <small class="text-muted">${new Date(status.created_at).toLocaleString()}</small>
                    </div>
                </div>
            `;
        });
    }
    
    return `
        <div class="row">
            <div class="col-md-8">
                <h6>Order Items</h6>
                <div class="mb-4">
                    ${itemsHTML}
                </div>
                
                <div class="d-flex justify-content-between fw-bold fs-5 pt-2 border-top">
                    <span>Total</span>
                    <span>ksh${parseFloat(order.total_amount).toFixed(2)}</span>
                </div>
            </div>
            
            <div class="col-md-4">
                <h6>Order Information</h6>
                <div class="mb-3">
                    <strong>Order #:</strong> ${order.order_number}<br>
                    <strong>Status:</strong> <span class="badge bg-primary">${order.status.replace('_', ' ').toUpperCase()}</span><br>
                    <strong>Payment:</strong> ${order.payment_method} 
                    <span class="badge ${order.payment_status === 'paid' ? 'bg-success' : 'bg-warning'}">${order.payment_status}</span><br>
                    ${order.pickup_time ? `<strong>Pickup:</strong> ${new Date(order.pickup_time).toLocaleString()}<br>` : ''}
                    ${order.estimated_ready_time ? `<strong>Est. Ready:</strong> ${new Date(order.estimated_ready_time).toLocaleString()}<br>` : ''}
                    <strong>Placed:</strong> ${new Date(order.created_at).toLocaleString()}
                </div>
                
                ${order.special_instructions ? `
                <div class="mb-3">
                    <h6>Special Instructions</h6>
                    <div class="bg-light p-2 rounded">${order.special_instructions}</div>
                </div>
                ` : ''}
                
                <h6>Order Progress</h6>
                <div class="order-timeline">
                    ${statusTimelineHTML}
                </div>
            </div>
        </div>
    `;
}
        
        function cancelOrder(orderId) {
            if (confirm('Are you sure you want to cancel this order?')) {
                fetch('ajax/cancel_order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ order_id: orderId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast('Order cancelled successfully', 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast(data.message || 'Failed to cancel order', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showToast('An error occurred', 'error');
                });
            }
        }
        
        function reorder(orderId) {
            fetch('ajax/reorder.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Items added to cart!', 'success');
                    setTimeout(() => window.location.href = 'cart.php', 1500);
                } else {
                    showToast(data.message || 'Failed to reorder', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred', 'error');
            });
        }
        
        function showToast(message, type) {
            const toast = document.createElement('div');
            toast.className = `alert alert-${type === 'success' ? 'success' : 'danger'} position-fixed`;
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
            }, 3000);
        }
        
        // Auto-refresh order status every 30 seconds for active orders
        setInterval(() => {
            const activeOrders = document.querySelectorAll('.order-card.status-confirmed, .order-card.status-preparing');
            if (activeOrders.length > 0) {
                location.reload();
            }
        }, 30000);
    </script>
</body>
</html>