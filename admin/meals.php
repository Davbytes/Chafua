<?php
require_once '../middleware/auth_middleware.php';
require_once '../classes/Admin.php';
require_once '../config/database.php'; // FIX: Use correct path to database.php
require_once '../classes/Meals.php';
require_once '../classes/Category.php';

$auth = checkAdminAuth();
$current_user = $auth->getCurrentUser();

$database = new Database();
$db = $database->getConnection();

// FIX: Add database connection check
if (!$db) {
    die("Database connection failed. Please check your database configuration.");
}

$meals = new Meals($db);
$categories = new Category($db);

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_meal':
                // Enhanced debugging
                error_log("=== ADD MEAL DEBUG START ===");
                error_log("POST data: " . print_r($_POST, true));
                error_log("FILES data: " . print_r($_FILES, true));
                
                try {
                    // FIX: Better validation and error handling
                    if (empty(trim($_POST['name']))) {
                        throw new Exception("Meal name is required");
                    }
                    
                    if (empty($_POST['price']) || !is_numeric($_POST['price']) || $_POST['price'] <= 0) {
                        throw new Exception("Valid price is required");
                    }
                    
                    $image_url = '';
                    if (isset($_FILES['image']) && $_FILES['image']['size'] > 0) {
                        error_log("Processing image upload...");
                        $image_url = $meals->uploadImage($_FILES['image']);
                        if ($image_url === false) {
                            // Don't fail the whole operation for image upload failure
                            error_log("Image upload failed, continuing without image");
                            $image_url = '';
                        } else {
                            error_log("Image uploaded successfully: " . $image_url);
                        }
                    }
                    
                    $meal_data = [
                        'name' => trim($_POST['name']),
                        'description' => trim($_POST['description'] ?? ''),
                        'price' => (float)$_POST['price'],
                        'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
                        'image_url' => $image_url,
                        'ingredients' => trim($_POST['ingredients'] ?? ''),
                        'preparation_time' => !empty($_POST['preparation_time']) ? (int)$_POST['preparation_time'] : 15,
                        'calories' => !empty($_POST['calories']) ? (int)$_POST['calories'] : 0,
                        'is_available' => isset($_POST['is_available']) ? 1 : 0
                    ];
                    
                    error_log("Processed meal data: " . print_r($meal_data, true));
                    
                    $result = $meals->addMeal($meal_data);
                    error_log("Add meal result: " . ($result ? 'SUCCESS' : 'FAILED'));
                    
                    if ($result) {
                        $message = 'Meal added successfully!';
                        $message_type = 'success';
                        error_log("Meal added successfully");
                    } else {
                        $message = 'Error adding meal. Please check the error logs for details.';
                        $message_type = 'danger';
                        error_log("Failed to add meal - check database and previous error logs");
                    }
                    
                } catch (Exception $e) {
                    error_log("Exception in add_meal: " . $e->getMessage());
                    error_log("Stack trace: " . $e->getTraceAsString());
                    $message = 'Error adding meal: ' . $e->getMessage();
                    $message_type = 'danger';
                }
                
                error_log("=== ADD MEAL DEBUG END ===");
                break;
                
            case 'edit_meal':
                try {
                    $image_url = $_POST['current_image'] ?? '';
                    if (isset($_FILES['image']) && $_FILES['image']['size'] > 0) {
                        $new_image = $meals->uploadImage($_FILES['image'], $_POST['meal_id']);
                        if ($new_image) {
                            $image_url = $new_image;
                        }
                    }
                    
                    $meal_data = [
                        'name' => trim($_POST['name']),
                        'description' => trim($_POST['description'] ?? ''),
                        'price' => (float)$_POST['price'],
                        'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
                        'image_url' => $image_url,
                        'ingredients' => trim($_POST['ingredients'] ?? ''),
                        'preparation_time' => !empty($_POST['preparation_time']) ? (int)$_POST['preparation_time'] : 15,
                        'calories' => !empty($_POST['calories']) ? (int)$_POST['calories'] : 0,
                        'is_available' => isset($_POST['is_available']) ? 1 : 0
                    ];
                    
                    if ($meals->updateMeal($_POST['meal_id'], $meal_data)) {
                        $message = 'Meal updated successfully!';
                        $message_type = 'success';
                    } else {
                        $message = 'Error updating meal. Please try again.';
                        $message_type = 'danger';
                    }
                } catch (Exception $e) {
                    error_log("Exception in edit_meal: " . $e->getMessage());
                    $message = 'Error updating meal: ' . $e->getMessage();
                    $message_type = 'danger';
                }
                break;
                
            case 'toggle_availability':
                if ($meals->toggleAvailability($_POST['meal_id'])) {
                    $message = 'Meal availability updated!';
                    $message_type = 'success';
                } else {
                    $message = 'Error updating meal availability.';
                    $message_type = 'danger';
                }
                break;
                
            case 'delete_meal':
                if ($meals->deleteMeal($_POST['meal_id'])) {
                    $message = 'Meal deleted successfully!';
                    $message_type = 'success';
                } else {
                    $message = 'Error deleting meal. It may have existing orders.';
                    $message_type = 'danger';
                }
                break;
        }
    }
}

// Get filters
$filters = [];
if (!empty($_GET['category'])) {
    $filters['category_id'] = $_GET['category'];
}
if (!empty($_GET['search'])) {
    $filters['search'] = $_GET['search'];
}
if (isset($_GET['availability'])) {
    $filters['is_available'] = $_GET['availability'];
}

$all_meals = $meals->getAllMeals($filters);
$all_categories = $categories->getAllCategories();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Meals - University Cafeteria Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            background-color: #343a40;
            min-height: 100vh;
        }
        .sidebar .nav-link {
            color: #adb5bd;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            color: #fff;
            background-color: #495057;
        }
        .meal-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
        }
        .meal-card {
            transition: transform 0.2s;
        }
        .meal-card:hover {
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 sidebar">
                <div class="position-sticky pt-3">
                    <div class="text-center text-white mb-4">
                        <h4><i class="fas fa-utensils"></i> Admin Panel</h4>
                        <small>Welcome, <?php echo htmlspecialchars($current_user['first_name']); ?></small>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="orders.php">
                                <i class="fas fa-shopping-bag"></i> Orders
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="meals.php">
                                <i class="fas fa-utensils"></i> Manage Meals
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="categories.php">
                                <i class="fas fa-tags"></i> Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="users.php">
                                <i class="fas fa-users"></i> Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="reports.php">
                                <i class="fas fa-chart-bar"></i> Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="settings.php">
                                <i class="fas fa-cog"></i> Settings
                            </a>
                        </li>
                        <li class="nav-item mt-3">
                            <a class="nav-link" href="../logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Manage Meals</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addMealModal">
                            <i class="fas fa-plus"></i> Add New Meal
                        </button>
                    </div>
                </div>

                <!-- Alert Messages -->
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                        <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label for="search" class="form-label">Search Meals</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                                       placeholder="Search by name or description">
                            </div>
                            <div class="col-md-3">
                                <label for="category" class="form-label">Category</label>
                                <select class="form-select" id="category" name="category">
                                    <option value="">All Categories</option>
                                    <?php foreach ($all_categories as $category): ?>
                                        <option value="<?php echo $category['id']; ?>" 
                                                <?php echo ($_GET['category'] ?? '') == $category['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($category['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="availability" class="form-label">Availability</label>
                                <select class="form-select" id="availability" name="availability">
                                    <option value="">All</option>
                                    <option value="1" <?php echo ($_GET['availability'] ?? '') === '1' ? 'selected' : ''; ?>>Available</option>
                                    <option value="0" <?php echo ($_GET['availability'] ?? '') === '0' ? 'selected' : ''; ?>>Unavailable</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">&nbsp;</label>
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-outline-primary">
                                        <i class="fas fa-search"></i> Filter
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Meals Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Image</th>
                                        <th>Name</th>
                                        <th>Category</th>
                                        <th>Price</th>
                                        <th>Prep Time</th>
                                        <th>Calories</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($all_meals as $meal): ?>
                                        <tr>
                                            <td>
                                                <?php if ($meal['image_url']): ?>
                                                    <img src="../<?php echo htmlspecialchars($meal['image_url']); ?>" 
                                                         alt="<?php echo htmlspecialchars($meal['name']); ?>" 
                                                         class="meal-image">
                                                <?php else: ?>
                                                    <div class="meal-image bg-light d-flex align-items-center justify-content-center">
                                                        <i class="fas fa-utensils text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($meal['name']); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars(substr($meal['description'], 0, 50)); ?>...</small>
                                            </td>
                                            <td><?php echo htmlspecialchars($meal['category_name'] ?? 'No Category'); ?></td>
                                            <td>$<?php echo number_format($meal['price'], 2); ?></td>
                                            <td><?php echo $meal['preparation_time']; ?> min</td>
                                            <td><?php echo $meal['calories']; ?> cal</td>
                                            <td>
                                                <span class="badge bg-<?php echo $meal['is_available'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $meal['is_available'] ? 'Available' : 'Unavailable'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm" role="group">
                                                    <button type="button" class="btn btn-outline-primary" 
                                                            onclick="editMeal(<?php echo htmlspecialchars(json_encode($meal)); ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="toggle_availability">
                                                        <input type="hidden" name="meal_id" value="<?php echo $meal['id']; ?>">
                                                        <button type="submit" class="btn btn-outline-warning" 
                                                                title="Toggle Availability">
                                                            <i class="fas fa-<?php echo $meal['is_available'] ? 'eye-slash' : 'eye'; ?>"></i>
                                                        </button>
                                                    </form>
                                                    <button type="button" class="btn btn-outline-danger" 
                                                            onclick="deleteMeal(<?php echo $meal['id']; ?>, '<?php echo htmlspecialchars($meal['name']); ?>')">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Meal Modal -->
    <div class="modal fade" id="addMealModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Meal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_meal">
                        
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="name" class="form-label">Meal Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="price" class="form-label">Price *</label>
                                    <input type="number" class="form-control" id="price" name="price" 
                                           step="0.01" min="0" required>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="category_id" class="form-label">Category</label>
                                    <select class="form-select" id="category_id" name="category_id">
                                        <option value="">Select Category</option>
                                        <?php foreach ($all_categories as $category): ?>
                                            <option value="<?php echo $category['id']; ?>">
                                                <?php echo htmlspecialchars($category['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="image" class="form-label">Image</label>
                                    <input type="file" class="form-control" id="image" name="image" 
                                           accept="image/*">
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="ingredients" class="form-label">Ingredients</label>
                            <textarea class="form-control" id="ingredients" name="ingredients" rows="2" 
                                      placeholder="List main ingredients separated by commas"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="preparation_time" class="form-label">Preparation Time (minutes)</label>
                                    <input type="number" class="form-control" id="preparation_time" 
                                           name="preparation_time" min="1" value="15">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="calories" class="form-label">Calories</label>
                                    <input type="number" class="form-control" id="calories" name="calories" min="0">
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_available" 
                                       name="is_available" checked>
                                <label class="form-check-label" for="is_available">
                                    Available for ordering
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Meal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Meal Modal -->
    <div class="modal fade" id="editMealModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Meal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data" id="editMealForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_meal">
                        <input type="hidden" name="meal_id" id="edit_meal_id">
                        <input type="hidden" name="current_image" id="edit_current_image">
                        
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="edit_name" class="form-label">Meal Name *</label>
                                    <input type="text" class="form-control" id="edit_name" name="name" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_price" class="form-label">Price *</label>
                                    <input type="number" class="form-control" id="edit_price" name="price" 
                                           step="1" min="0" required>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="edit_description" class="form-label">Description</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_category_id" class="form-label">Category</label>
                                    <select class="form-select" id="edit_category_id" name="category_id">
                                        <option value="">Select Category</option>
                                        <?php foreach ($all_categories as $category): ?>
                                            <option value="<?php echo $category['id']; ?>">
                                                <?php echo htmlspecialchars($category['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_image" class="form-label">Image</label>
                                    <input type="file" class="form-control" id="edit_image" name="image" 
                                           accept="image/*">
                                    <small class="text-muted">Leave empty to keep current image</small>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="edit_ingredients" class="form-label">Ingredients</label>
                            <textarea class="form-control" id="edit_ingredients" name="ingredients" rows="2"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_preparation_time" class="form-label">Preparation Time (minutes)</label>
                                    <input type="number" class="form-control" id="edit_preparation_time" 
                                           name="preparation_time" min="1">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_calories" class="form-label">Calories</label>
                                    <input type="number" class="form-control" id="edit_calories" name="calories" min="0">
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_available" 
                                       name="is_available">
                                <label class="form-check-label" for="edit_is_available">
                                    Available for ordering
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Meal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteMealModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the meal "<span id="delete_meal_name"></span>"?</p>
                    <p class="text-muted"><small>If this meal has existing orders, it will be marked as unavailable instead of being deleted.</small></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form method="POST" style="display: inline;" id="deleteMealForm">
                        <input type="hidden" name="action" value="delete_meal">
                        <input type="hidden" name="meal_id" id="delete_meal_id">
                        <button type="submit" class="btn btn-danger">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editMeal(meal) {
            document.getElementById('edit_meal_id').value = meal.id;
            document.getElementById('edit_name').value = meal.name;
            document.getElementById('edit_description').value = meal.description || '';
            document.getElementById('edit_price').value = meal.price;
            document.getElementById('edit_category_id').value = meal.category_id || '';
            document.getElementById('edit_current_image').value = meal.image_url || '';
            document.getElementById('edit_ingredients').value = meal.ingredients || '';
            document.getElementById('edit_preparation_time').value = meal.preparation_time;
            document.getElementById('edit_calories').value = meal.calories || '';
            document.getElementById('edit_is_available').checked = meal.is_available == 1;
            
            new bootstrap.Modal(document.getElementById('editMealModal')).show();
        }

        function deleteMeal(mealId, mealName) {
            document.getElementById('delete_meal_id').value = mealId;
            document.getElementById('delete_meal_name').textContent = mealName;
            
            new bootstrap.Modal(document.getElementById('deleteMealModal')).show();
        }
    </script>
</body>
</html>