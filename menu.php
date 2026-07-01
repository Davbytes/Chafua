<?php
require_once 'config/database.php';
require_once 'classes/Auth.php';
require_once 'classes/Menu.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$menu = new Menu($db);

// Require login
$auth->requireLogin();
$current_user = $auth->getCurrentUser();

// Get categories and meals
$categories = $menu->getCategories();
$selected_category = isset($_GET['category']) ? $_GET['category'] : null;
$search_term = isset($_GET['search']) ? $_GET['search'] : '';

if ($search_term) {
    $meals = $menu->searchMeals($search_term, $selected_category);
} else {
    $meals = $menu->getMealsByCategory($selected_category);
}

// Group meals by category for display
$meals_by_category = [];
foreach ($meals as $meal) {
    $meals_by_category[$meal['category_name']][] = $meal;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu - University Cafeteria</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .meal-card {
            transition: transform 0.2s;
            height: 100%;
        }
        .meal-card:hover {
            transform: translateY(-5px);
        }
        .meal-image {
            height: 200px;
            object-fit: cover;
        }
        .dietary-badges .badge {
            margin-right: 5px;
        }
        .price-badge {
            font-size: 1.2em;
            font-weight: bold;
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
                <a class="nav-link" href="cart.php">
                    <i class="fas fa-shopping-cart"></i> Cart
                </a>
                <a class="nav-link" href="orders.php">Orders</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Search and Filter Section -->
        <div class="row mb-4">
            <div class="col-md-8">
                <form method="GET" class="d-flex">
                    <input type="text" name="search" class="form-control me-2" 
                           placeholder="Search meals..." value="<?php echo htmlspecialchars($search_term); ?>">
                    <button type="submit" class="btn btn-outline-primary">
                        <i class="fas fa-search"></i>
                    </button>
                </form>
            </div>
            <div class="col-md-4">
                <select name="category" class="form-select" onchange="filterByCategory(this.value)">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category['id']; ?>" 
                                <?php echo ($selected_category == $category['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($category['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Meals Display -->
        <?php if (empty($meals_by_category)): ?>
            <div class="alert alert-info text-center">
                <i class="fas fa-info-circle"></i> No meals found. Try adjusting your search or category filter.
            </div>
        <?php else: ?>
            <?php foreach ($meals_by_category as $category_name => $category_meals): ?>
                <div class="mb-5">
                    <h3 class="mb-4">
                        <i class="fas fa-utensils text-primary"></i> <?php echo htmlspecialchars($category_name); ?>
                    </h3>
                    <div class="row">
                        <?php foreach ($category_meals as $meal): ?>
                            <div class="col-md-6 col-lg-4 mb-4">
                                <div class="card meal-card">
                                    <?php if ($meal['image_url']): ?>
                                        <img src="<?php echo htmlspecialchars($meal['image_url']); ?>" 
                                             class="card-img-top meal-image" 
                                             alt="<?php echo htmlspecialchars($meal['name']); ?>">
                                    <?php else: ?>
                                        <div class="card-img-top meal-image bg-light d-flex align-items-center justify-content-center">
                                            <i class="fas fa-utensils fa-3x text-muted"></i>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="card-body d-flex flex-column">
                                        <h5 class="card-title"><?php echo htmlspecialchars($meal['name']); ?></h5>
                                        <p class="card-text flex-grow-1"><?php echo htmlspecialchars($meal['description']); ?></p>
                                        
                                        <!-- Dietary Information -->
                                        <div class="dietary-badges mb-2">
                                            <?php if ($meal['is_vegetarian']): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-leaf"></i> Vegetarian
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($meal['is_vegan']): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-seedling"></i> Vegan
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($meal['calories']): ?>
                                                <span class="badge bg-info">
                                                    <?php echo $meal['calories']; ?> cal
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Price and Add to Cart -->
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="badge bg-primary price-badge">
                                                ksh<?php echo number_format($meal['final_price'], 2); ?>
                                            </span>
                                            
                                            <?php if ($meal['final_availability']): ?>
                                                <button class="btn btn-outline-primary" 
                                                        onclick="addToCart(<?php echo $meal['id']; ?>)">
                                                    <i class="fas fa-plus"></i> Add to Cart
                                                </button>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Not Available</span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Stock Information -->
                                        <?php if ($meal['daily_stock'] !== null): ?>
                                            <small class="text-muted mt-1">
                                                Stock: <?php echo $meal['daily_stock']; ?> remaining
                                            </small>
                                        <?php endif; ?>
                                        
                                        <!-- Additional Info -->
                                        <div class="mt-2">
                                            <small class="text-muted">
                                                <i class="fas fa-clock"></i> 
                                                Prep time: <?php echo $meal['prep_time_minutes']; ?> min
                                            </small>
                                            <?php if ($meal['allergens']): ?>
                                                <br>
                                                <small class="text-warning">
                                                    <i class="fas fa-exclamation-triangle"></i>
                                                    Allergens: <?php echo htmlspecialchars($meal['allergens']); ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function filterByCategory(categoryId) {
            const url = new URL(window.location);
            if (categoryId) {
                url.searchParams.set('category', categoryId);
            } else {
                url.searchParams.delete('category');
            }
            window.location.href = url.toString();
        }
        
        function addToCart(mealId) {
            fetch('ajax/add_to_cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    meal_id: mealId,
                    quantity: 1
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    showToast('Item added to cart!', 'success');
                    // Update cart count if you have one
                    updateCartCount();
                } else {
                    showToast(data.message || 'Failed to add item to cart', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred', 'error');
            });
        }
        
        function showToast(message, type) {
            // Simple toast notification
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
        
        function updateCartCount() {
            // Fetch and update cart count - implement based on your needs
            fetch('ajax/get_cart_count.php')
            .then(response => response.json())
            .then(data => {
                // Update cart badge if you have one
                const cartBadge = document.querySelector('.cart-count');
                if (cartBadge) {
                    cartBadge.textContent = data.count;
                }
            });
        }
    </script>
</body>
</html>
