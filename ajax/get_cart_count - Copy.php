<?php
// ajax/get_cart_count.php
require_once '../config/database.php';
require_once '../classes/Auth.php';
require_once '../classes/Cart.php';

header('Content-Type: application/json');

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$cart = new Cart($db);

if (!$auth->isLoggedIn()) {
    echo json_encode(['count' => 0]);
    exit;
}

$current_user = $auth->getCurrentUser();
$count = $cart->getCartCount($current_user['id']);

echo json_encode(['count' => $count]);
?>