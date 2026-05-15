<?php
session_start();
// ====== DATABASE CONFIGURATION ======
$host = 'localhost';
$dbname = 'elisa_pharmacy';
$username = 'root';
$password = '';
try {
$pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
die("Database connection failed: " . $e->getMessage());
}
// ====== CREATE TABLES IF NOT EXISTS ======
try {
// Admin users table
$pdo->exec("CREATE TABLE IF NOT EXISTS admin_users (
id INT AUTO_INCREMENT PRIMARY KEY,
username VARCHAR(255) NOT NULL UNIQUE,
password VARCHAR(255) NOT NULL,
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Insert default admin if not exists
$stmt = $pdo->query("SELECT COUNT(*) FROM admin_users");
if ($stmt->fetchColumn() == 0) {
$hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
$pdo->prepare("INSERT INTO admin_users (username, password) VALUES (?, ?)")
->execute(['admin', $hashedPassword]);
}
// Products table
$pdo->exec("CREATE TABLE IF NOT EXISTS products (
id INT AUTO_INCREMENT PRIMARY KEY,
name VARCHAR(255) NOT NULL,
description TEXT,
price DECIMAL(10,2) NOT NULL,
image VARCHAR(255),
category VARCHAR(100),
stock INT DEFAULT 0,
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Cart table
$pdo->exec("CREATE TABLE IF NOT EXISTS cart (
id INT AUTO_INCREMENT PRIMARY KEY,
session_id VARCHAR(255) NOT NULL,
product_id INT NOT NULL,
quantity INT DEFAULT 1,
added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// ====== ORDERS table ======
$pdo->exec("CREATE TABLE IF NOT EXISTS orders (
id INT AUTO_INCREMENT PRIMARY KEY,
session_id VARCHAR(255) NOT NULL,
user_email VARCHAR(255),
customer_name VARCHAR(255),
customer_email VARCHAR(255),
customer_phone VARCHAR(20),
customer_address TEXT,
total_amount DECIMAL(10,2) NOT NULL,
status VARCHAR(50) DEFAULT 'pending',
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
try {
$pdo->exec("ALTER TABLE orders ADD COLUMN user_email VARCHAR(255) AFTER session_id");
} catch(PDOException $e) {
// Column already exists
}
// Order items table
$pdo->exec("CREATE TABLE IF NOT EXISTS order_items (
id INT AUTO_INCREMENT PRIMARY KEY,
order_id INT NOT NULL,
product_id INT NOT NULL,
product_name VARCHAR(255),
quantity INT NOT NULL,
price DECIMAL(10,2) NOT NULL,
FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// ====== NEW: ACTIVITY LOGS TABLE ======
$pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (
id INT AUTO_INCREMENT PRIMARY KEY,
user_type VARCHAR(50) NOT NULL,
user_id VARCHAR(255),
user_email VARCHAR(255),
user_name VARCHAR(255),
action VARCHAR(50) NOT NULL,
ip_address VARCHAR(45),
user_agent TEXT,
session_id VARCHAR(255),
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Insert sample products if table is empty
$stmt = $pdo->query("SELECT COUNT(*) FROM products");
$count = $stmt->fetchColumn();
if ($count == 0) {
$sampleProducts = [
['Vitamin D3 5000 IU', 'High-strength vitamin D supplement for bone health', 12.99, 'vitamin-d.png', 'Supplements', 50],
['Allergy Relief Tablets', 'Fast-acting allergy relief for seasonal allergies', 9.49, 'allergy.png', 'Medications', 30],
['Alcohol-Based Sanitizer', '70% alcohol hand sanitizer, kills 99.9% of germs', 4.99, 'sanitizer.png', 'Hygiene', 100],
['Ibuprofen 200mg', 'Pain relief and fever reducer, 50 tablets', 6.79, 'ibuprofen.png', 'Medications', 40],
['Multivitamin Daily', 'Complete daily multivitamin with essential nutrients', 15.99, 'multivitamin.png', 'Supplements', 60],
['Digital Thermometer', 'Accurate digital thermometer with quick reading', 8.99, 'thermometer.png', 'Medical Devices', 25],
['First Aid Kit', 'Complete first aid kit with 50+ items', 19.99, 'first-aid.png', 'Emergency', 20],
['Face Masks (50pk)', 'Disposable face masks, 3-ply protection', 14.99, 'masks.png', 'Hygiene', 80],
['Blood Pressure Monitor', 'Automatic digital blood pressure monitor', 29.99, 'bp-monitor.png', 'Medical Devices', 15],
['Cough Syrup', 'Soothing cough syrup for dry and wet coughs', 7.49, 'cough-syrup.png', 'Medications', 35]
];
$stmt = $pdo->prepare("INSERT INTO products (name, description, price, image, category, stock) VALUES (?, ?, ?, ?, ?, ?)");
foreach ($sampleProducts as $product) {
$stmt->execute($product);
}
}
} catch(PDOException $e) {
echo "Error creating tables: " . $e->getMessage();
}
// ====== LOG FUNCTION ======
function logActivity($pdo, $userType, $userId, $userEmail, $userName, $action) {
try {
$stmt = $pdo->prepare("INSERT INTO activity_logs (user_type, user_id, user_email, user_name, action, ip_address, user_agent, session_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->execute([
$userType,
$userId,
$userEmail,
$userName,
$action,
$_SERVER['REMOTE_ADDR'] ?? 'Unknown',
$_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
session_id()
]);
return true;
} catch(PDOException $e) {
error_log("Log error: " . $e->getMessage());
return false;
}
}
// ====== HANDLE THEME SETTINGS ======
if (isset($_POST['set_theme'])) {
$_SESSION['site_background'] = $_POST['bg_color'] ?? '#1e1e1e';
$_SESSION['navbar_color'] = $_POST['nav_color'] ?? '#2e7d32';
$_SESSION['text_color'] = $_POST['text_color'] ?? '#ffffff';
$_SESSION['card_background'] = $_POST['card_background'] ?? '#252526';
header('Location: ' . $_SERVER['HTTP_REFERER']);
exit;
}
$siteBackground = $_SESSION['site_background'] ?? '#1e1e1e';
$navbarColor = $_SESSION['navbar_color'] ?? '#2e7d32';
$textColor = $_SESSION['text_color'] ?? '#ffffff';
$cardBackground = $_SESSION['card_background'] ?? '#252526';
// ====== HANDLE ADMIN LOGIN/LOGOUT ======
if (isset($_GET['action'])) {
if ($_GET['action'] == 'admin_login' && $_SERVER['REQUEST_METHOD'] == 'POST') {
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';
$stmt = $pdo->prepare("SELECT * FROM admin_users WHERE username = ?");
$stmt->execute([$username]);
$admin = $stmt->fetch();
if ($admin && password_verify($password, $admin['password'])) {
$_SESSION['admin_logged_in'] = true;
$_SESSION['admin_username'] = $admin['username'];
$_SESSION['admin_id'] = $admin['id'];
// ====== LOG ADMIN LOGIN ======
logActivity($pdo, 'admin', $admin['id'], '', $admin['username'], 'login');
header('Location: index.php?page=admin_dashboard');
exit;
} else {
$_SESSION['admin_error'] = "Invalid credentials";
header('Location: index.php?page=admin');
exit;
}
}
if ($_GET['action'] == 'admin_logout') {
// ====== LOG ADMIN LOGOUT ======
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in']) {
logActivity($pdo, 'admin', $_SESSION['admin_id'] ?? '', '', $_SESSION['admin_username'] ?? '', 'logout');
}
unset($_SESSION['admin_logged_in'], $_SESSION['admin_username'], $_SESSION['admin_id']);
header('Location: index.php');
exit;
}
// ====== SIMPLE USER LOGIN ======
if ($_GET['action'] == 'user_login' && $_SERVER['REQUEST_METHOD'] == 'POST') {
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$name = trim($_POST['name'] ?? '');
if (!empty($email)) {
$_SESSION['user_logged_in'] = true;
$_SESSION['user_email'] = $email;
$_SESSION['user_name'] = !empty($name) ? $name : explode('@', $email)[0];
$_SESSION['user_id'] = session_id();
$_SESSION['success_message'] = "Murakaze neza, " . $_SESSION['user_name'] . "!";
// ====== LOG USER LOGIN ======
logActivity($pdo, 'user', $_SESSION['user_id'], $email, $_SESSION['user_name'], 'login');
header('Location: index.php?page=home');
exit;
} else {
$_SESSION['user_error'] = "Shyiramo email";
header('Location: index.php?page=login');
exit;
}
}
if ($_GET['action'] == 'user_logout') {
// ====== LOG USER LOGOUT ======
if (isset($_SESSION['user_logged_in']) && $_SESSION['user_logged_in']) {
logActivity($pdo, 'user', $_SESSION['user_id'] ?? '', $_SESSION['user_email'] ?? '', $_SESSION['user_name'] ?? '', 'logout');
}
unset($_SESSION['user_logged_in'], $_SESSION['user_email'], $_SESSION['user_name'], $_SESSION['user_id']);
$_SESSION['success_message'] = "Wasohotse neza!";
header('Location: index.php');
exit;
}
}
// ====== ADMIN ACTIONS ======
if (isset($_SESSION['admin_logged_in']) && $_SERVER['REQUEST_METHOD'] == 'POST') {
if (isset($_POST['add_product'])) {
$stmt = $pdo->prepare("INSERT INTO products (name, description, price, category, stock) VALUES (?, ?, ?, ?, ?)");
$stmt->execute([$_POST['name'], $_POST['description'], $_POST['price'], $_POST['category'], $_POST['stock']]);
$_SESSION['admin_success'] = "Product added!";
// ====== LOG PRODUCT ADD ======
logActivity($pdo, 'admin', $_SESSION['admin_id'] ?? '', '', $_SESSION['admin_username'] ?? '', 'add_product');
header('Location: index.php?page=admin_products');
exit;
}
if (isset($_POST['update_product'])) {
$stmt = $pdo->prepare("UPDATE products SET name=?, description=?, price=?, category=?, stock=? WHERE id=?");
$stmt->execute([$_POST['name'], $_POST['description'], $_POST['price'], $_POST['category'], $_POST['stock'], $_POST['product_id']]);
$_SESSION['admin_success'] = "Product updated!";
logActivity($pdo, 'admin', $_SESSION['admin_id'] ?? '', '', $_SESSION['admin_username'] ?? '', 'update_product');
header('Location: index.php?page=admin_products');
exit;
}
if (isset($_POST['delete_product'])) {
$stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
$stmt->execute([$_POST['product_id']]);
$_SESSION['admin_success'] = "Product deleted!";
logActivity($pdo, 'admin', $_SESSION['admin_id'] ?? '', '', $_SESSION['admin_username'] ?? '', 'delete_product');
header('Location: index.php?page=admin_products');
exit;
}
if (isset($_POST['update_order'])) {
$stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
$stmt->execute([$_POST['status'], $_POST['order_id']]);
$_SESSION['admin_success'] = "Order updated!";
logActivity($pdo, 'admin', $_SESSION['admin_id'] ?? '', '', $_SESSION['admin_username'] ?? '', 'update_order');
header('Location: index.php?page=admin_orders');
exit;
}
if (isset($_POST['delete_order'])) {
$stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
$stmt->execute([$_POST['order_id']]);
$_SESSION['admin_success'] = "Order deleted!";
logActivity($pdo, 'admin', $_SESSION['admin_id'] ?? '', '', $_SESSION['admin_username'] ?? '', 'delete_order');
header('Location: index.php?page=admin_orders');
exit;
}
}
// ====== CART FUNCTIONS ======
function getCartItems($pdo, $sessionId) {
$stmt = $pdo->prepare("SELECT c.id, c.product_id, c.quantity, p.name, p.price, p.image, p.stock FROM cart c JOIN products p ON c.product_id = p.id WHERE c.session_id = ?");
$stmt->execute([$sessionId]);
return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function addToCart($pdo, $sessionId, $productId, $quantity = 1) {
$stmt = $pdo->prepare("SELECT id, quantity FROM cart WHERE session_id = ? AND product_id = ?");
$stmt->execute([$sessionId, $productId]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);
if ($existing) {
$newQty = $existing['quantity'] + $quantity;
$stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
$stmt->execute([$newQty, $existing['id']]);
} else {
$stmt = $pdo->prepare("INSERT INTO cart (session_id, product_id, quantity) VALUES (?, ?, ?)");
$stmt->execute([$sessionId, $productId, $quantity]);
}
return true;
}
function updateCartQuantity($pdo, $cartId, $quantity) {
if ($quantity <= 0) {
removeFromCart($pdo, $cartId);
return true;
}
$stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
$stmt->execute([$quantity, $cartId]);
return true;
}
function removeFromCart($pdo, $cartId) {
$stmt = $pdo->prepare("DELETE FROM cart WHERE id = ?");
$stmt->execute([$cartId]);
return true;
}
function clearCart($pdo, $sessionId) {
$stmt = $pdo->prepare("DELETE FROM cart WHERE session_id = ?");
$stmt->execute([$sessionId]);
return true;
}
function getCartTotal($pdo, $sessionId) {
$stmt = $pdo->prepare("SELECT SUM(c.quantity * p.price) as total FROM cart c JOIN products p ON c.product_id = p.id WHERE c.session_id = ?");
$stmt->execute([$sessionId]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
return $result['total'] ?? 0;
}
function getCartCount($pdo, $sessionId) {
$stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) as count FROM cart WHERE session_id = ?");
$stmt->execute([$sessionId]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
return (int)($result['count'] ?? 0);
}
// ====== ORDER FUNCTIONS ======
function placeOrder($pdo, $sessionId, $customerData, $userEmail = null) {
$cartItems = getCartItems($pdo, $sessionId);
$total = getCartTotal($pdo, $sessionId);
if (empty($cartItems)) {
return false;
}
if (empty($customerData['name']) || empty($customerData['email']) || empty($customerData['phone']) || empty($customerData['address'])) {
return false;
}
try {
$pdo->beginTransaction();
$stmt = $pdo->prepare("INSERT INTO orders (session_id, user_email, customer_name, customer_email, customer_phone, customer_address, total_amount, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'completed')");
$stmt->execute([
$sessionId,
$userEmail,
$customerData['name'],
$customerData['email'],
$customerData['phone'],
$customerData['address'],
$total
]);
$orderId = $pdo->lastInsertId();
$stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, price) VALUES (?, ?, ?, ?, ?)");
foreach ($cartItems as $item) {
$stmt->execute([$orderId, $item['product_id'], $item['name'], $item['quantity'], $item['price']]);
}
clearCart($pdo, $sessionId);
$pdo->commit();
return $orderId;
} catch(PDOException $e) {
$pdo->rollBack();
error_log("Order error: " . $e->getMessage());
return false;
}
}
function getOrders($pdo, $sessionId, $userEmail = null) {
if ($userEmail) {
$stmt = $pdo->prepare("SELECT * FROM orders WHERE user_email = ? OR session_id = ? ORDER BY created_at DESC");
$stmt->execute([$userEmail, $sessionId]);
} else {
$stmt = $pdo->prepare("SELECT * FROM orders WHERE session_id = ? ORDER BY created_at DESC");
$stmt->execute([$sessionId]);
}
return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function getOrderItems($pdo, $orderId) {
$stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$stmt->execute([$orderId]);
return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
// ====== GET ALL PRODUCTS ======
$stmt = $pdo->query("SELECT * FROM products ORDER BY created_at DESC");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
// ====== SESSION ID FOR CART ======
if (!isset($_SESSION['cart_session_id'])) {
$_SESSION['cart_session_id'] = session_id();
}
$cartSessionId = $_SESSION['cart_session_id'];
// ====== CART ITEMS ======
$cartItems = getCartItems($pdo, $cartSessionId);
$cartTotal = getCartTotal($pdo, $cartSessionId);
$cartCount = getCartCount($pdo, $cartSessionId);
// Create a map of cart items for quick lookup on products page
$cartMap = [];
foreach($cartItems as $item) {
$cartMap[$item['product_id']] = $item;
}
// ====== USER SESSION VARS ======
$isUserLoggedIn = isset($_SESSION['user_logged_in']) && $_SESSION['user_logged_in'];
$userEmail = $_SESSION['user_email'] ?? null;
$userName = $_SESSION['user_name'] ?? 'Umukiriya';
// ====== HANDLE CART ACTIONS ======
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['set_theme'])) {
if (isset($_POST['add_to_cart'])) {
$productId = $_POST['product_id'];
$quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;
addToCart($pdo, $cartSessionId, $productId, $quantity);
$currentPage = isset($_GET['page']) ? $_GET['page'] : 'home';
header('Location: index.php?page=' . $currentPage);
exit;
}
if (isset($_POST['update_cart'])) {
    $updateSuccess = false;
    foreach ($_POST['quantities'] as $cartId => $quantity) {
        $qty = intval($quantity);
        // Check stock before updating
        $stmt = $pdo->prepare("SELECT p.stock FROM cart c JOIN products p ON c.product_id = p.id WHERE c.id = ?");
        $stmt->execute([$cartId]);
        $stock = $stmt->fetchColumn();
        
        if ($stock !== false && $qty > $stock) {
            $_SESSION['error_message'] = "Cannot update quantity higher than available stock.";
            header('Location: index.php?page=cart');
            exit;
        }
        
        updateCartQuantity($pdo, $cartId, $qty);
        $updateSuccess = true;
    }
    if ($updateSuccess) {
        $_SESSION['success_message'] = "Cart updated successfully!";
    }
    header('Location: index.php?page=cart');
    exit;
}
if (isset($_POST['remove_from_cart'])) {
$cartId = $_POST['cart_id'];
removeFromCart($pdo, $cartId);
header('Location: index.php?page=cart');
exit;
}
if (isset($_POST['clear_cart'])) {
clearCart($pdo, $cartSessionId);
header('Location: index.php?page=cart');
exit;
}
if (isset($_POST['place_order'])) {
$customerData = [
'name' => trim($_POST['customer_name']),
'email' => trim($_POST['customer_email']),
'phone' => trim($_POST['customer_phone']),
'address' => trim($_POST['customer_address'])
];
if (empty($customerData['name']) || empty($customerData['email']) || empty($customerData['phone']) || empty($customerData['address'])) {
$_SESSION['error_message'] = "Please fill in all required fields!";
header('Location: index.php?page=checkout');
exit;
}
$orderId = placeOrder($pdo, $cartSessionId, $customerData, $userEmail);
if ($orderId) {
$_SESSION['success_message'] = "Commande yoherejwe neza! Order ID: #$orderId";
if ($isUserLoggedIn) {
logActivity($pdo, 'user', $_SESSION['user_id'] ?? '', $userEmail, $userName, 'place_order');
}
header('Location: index.php?page=orders');
exit;
} else {
$_SESSION['error_message'] = "Habaye ikibazo. Ongera ugerageze.";
header('Location: index.php?page=checkout');
exit;
}
}
if (isset($_POST['cancel_order'])) {
$orderId = $_POST['order_id'];
$stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ? AND (session_id = ? OR user_email = ?)");
$stmt->execute([$orderId, $cartSessionId, $userEmail]);
$_SESSION['success_message'] = "Order cancelled!";
header('Location: index.php?page=orders');
exit;
}
}
// ====== PAGE HANDLING ======
$page = isset($_GET['page']) ? $_GET['page'] : 'home';
$isAdmin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'];
$successMessage = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : '';
$errorMessage = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : '';
$adminSuccess = isset($_SESSION['admin_success']) ? $_SESSION['admin_success'] : '';
$adminError = isset($_SESSION['admin_error']) ? $_SESSION['admin_error'] : '';
$userError = isset($_SESSION['user_error']) ? $_SESSION['user_error'] : '';
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);
unset($_SESSION['admin_success']);
unset($_SESSION['admin_error']);
unset($_SESSION['user_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Elisa Pharmacy</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Poppins', sans-serif; line-height: 1.6; color: <?php echo $textColor; ?>; background-color: <?php echo $siteBackground; ?>; transition: all 0.3s; }
a { text-decoration: none; color: inherit; }
ul { list-style: none; }
.container { width: 90%; max-width: 1200px; margin: 0 auto; padding: 0 15px; }
.btn { display: inline-block; padding: 10px 24px; background-color: <?php echo $navbarColor; ?>; color: white; border-radius: 5px; font-weight: 600; cursor: pointer; border: none; transition: 0.3s; }
.btn:hover { opacity: 0.9; }
.btn-secondary { background-color: #757575; }
.btn-danger { background-color: #d32f2f; }
.btn-warning { background-color: #ff9800; }
.btn-login { background-color: #ff9800; }
.btn-small { padding: 5px 15px; font-size: 0.9rem; }
section { padding: 60px 0; }
h1, h2, h3 { margin-bottom: 20px; color: <?php echo $navbarColor; ?>; }
header { background-color: <?php echo $cardBackground; ?>; box-shadow: 0 2px 10px rgba(0,0,0,0.3); position: sticky; top: 0; z-index: 100; }
.navbar { display: flex; justify-content: space-between; align-items: center; padding: 15px 0; }
.logo { font-size: 24px; font-weight: 700; color: <?php echo $navbarColor; ?>; }
.nav-links { display: flex; gap: 25px; align-items: center; }
.nav-links a { font-weight: 500; }
.cart-icon { position: relative; cursor: pointer; }
.cart-count { position: absolute; top: -10px; right: -10px; background-color: #d32f2f; color: white; font-size: 11px; font-weight: bold; min-width: 20px; height: 20px; border-radius: 50%; display: flex; align-items: center; justify-content: center; padding: 0 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.3); }
.mobile-menu-btn { display: none; font-size: 24px; cursor: pointer; }
.user-auth-box { max-width: 400px; margin: 50px auto; background: <?php echo $cardBackground; ?>; padding: 30px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.3); border: 1px solid #3c3c3c; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
.form-group input, .form-group textarea, .form-group select { width: 100%; padding: 10px; border: 1px solid #3c3c3c; border-radius: 5px; background: <?php echo $siteBackground; ?>; color: <?php echo $textColor; ?>; }
.alert { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
.alert-success { background-color: #e8f5e9; color: #2e7d32; }
.alert-error { background-color: #ffebee; color: #c62828; }
.products-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 30px; margin-top: 30px; }
.product-card { background: <?php echo $cardBackground; ?>; border-radius: 10px; padding: 15px; border: 1px solid #3c3c3c; transition: transform 0.3s; position: relative; }
.product-card:hover { transform: translateY(-5px); }
.product-image { width: 100%; height: 180px; display: flex; align-items: center; justify-content: center; background-color: #f5f5f5; margin-bottom: 15px; border-radius: 5px; }
.product-image img { max-width: 80%; max-height: 80%; }
.product-actions { display: flex; gap: 10px; margin-top: 10px; flex-wrap: wrap; }
.quantity-input { width: 60px; padding: 8px; border: 1px solid #3c3c3c; border-radius: 4px; text-align: center; background: <?php echo $siteBackground; ?>; color: <?php echo $textColor; ?>; }
footer { background-color: #1b5e20; color: white; padding: 40px 0 20px; text-align: center; }
.settings-dropdown { position: relative; }
.settings-btn { background: <?php echo $navbarColor; ?>; color: white; padding: 8px 15px; border-radius: 5px; cursor: pointer; border: none; font-weight: 500; }
.settings-menu { display: none; position: absolute; right: 0; top: 100%; background: <?php echo $cardBackground; ?>; padding: 20px; border-radius: 8px; box-shadow: 0 8px 24px rgba(0,0,0,0.3); margin-top: 10px; z-index: 1000; min-width: 350px; border: 1px solid #3c3c3c; max-height: 500px; overflow-y: auto; }
.settings-menu.active { display: block; }
.settings-menu h4 { margin-bottom: 10px; font-size: 0.85rem; color: <?php echo $textColor; ?>; text-transform: uppercase; letter-spacing: 1px; }
.color-section { margin-bottom: 15px; }
.color-options { display: flex; gap: 8px; flex-wrap: wrap; }
.color-btn { width: 30px; height: 30px; border-radius: 4px; cursor: pointer; border: 2px solid transparent; transition: transform 0.2s; }
.color-btn:hover { transform: scale(1.15); }
.cart-table { width: 100%; border-collapse: collapse; background: <?php echo $cardBackground; ?>; border-radius: 10px; overflow: hidden; border: 1px solid #3c3c3c; }
.cart-table th, .cart-table td { padding: 15px; text-align: left; border-bottom: 1px solid #3c3c3c; color: <?php echo $textColor; ?>; }
.cart-table th { background-color: <?php echo $navbarColor; ?>; color: white; }
.order-card { background: <?php echo $cardBackground; ?>; padding: 20px; border-radius: 10px; margin-bottom: 20px; border: 1px solid #3c3c3c; }
.empty-cart { text-align: center; padding: 60px 20px; background: <?php echo $cardBackground; ?>; border-radius: 10px; border: 1px solid #3c3c3c; }
.admin-login-box, .admin-dashboard { background: <?php echo $cardBackground; ?>; padding: 30px; border-radius: 10px; border: 1px solid #3c3c3c; }
.hero { background: linear-gradient(135deg, #e8f5e9, #c8e6c9); padding: 80px 0; text-align: center; }
.hero h1 { color: #1b5e20; }
.hero p { color: #333; max-width: 700px; margin: 0 auto 30px; }
.services-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 30px; margin-top: 30px; }
.service-card { background: <?php echo $cardBackground; ?>; padding: 30px; border-radius: 10px; text-align: center; border: 1px solid #3c3c3c; }
.ai-chatbot { position: fixed; bottom: 30px; right: 30px; z-index: 1000; }
.chatbot-toggle { width: 60px; height: 60px; border-radius: 50%; background: <?php echo $navbarColor; ?>; color: white; border: none; cursor: pointer; font-size: 28px; box-shadow: 0 4px 12px rgba(0,0,0,0.3); }
.chatbot-window { display: none; position: absolute; bottom: 80px; right: 0; width: 350px; height: 500px; background: <?php echo $cardBackground; ?>; border-radius: 15px; box-shadow: 0 8px 24px rgba(0,0,0,0.3); overflow: hidden; flex-direction: column; border: 1px solid #3c3c3c; }
.chatbot-window.active { display: flex; }
.chatbot-header { background: <?php echo $navbarColor; ?>; color: white; padding: 15px; display: flex; justify-content: space-between; align-items: center; }
.chatbot-messages { flex: 1; overflow-y: auto; padding: 15px; background: <?php echo $siteBackground; ?>; }
.chat-message { margin-bottom: 15px; padding: 10px 15px; border-radius: 15px; max-width: 80%; }
.chat-message.bot { background: <?php echo $cardBackground; ?>; color: <?php echo $textColor; ?>; }
.chat-message.user { background: <?php echo $navbarColor; ?>; color: white; margin-left: auto; }
.chatbot-input { display: flex; padding: 15px; border-top: 1px solid #3c3c3c; background: <?php echo $cardBackground; ?>; }
.chatbot-input input { flex: 1; padding: 10px 15px; border: 1px solid #3c3c3c; border-radius: 25px; outline: none; background: <?php echo $siteBackground; ?>; color: <?php echo $textColor; ?>; }
.chatbot-input button { margin-left: 10px; padding: 10px 20px; background: <?php echo $navbarColor; ?>; color: white; border: none; border-radius: 25px; cursor: pointer; }
.page-actions { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 20px; padding: 10px; background: <?php echo $cardBackground; ?>; border-radius: 5px; border: 1px solid #3c3c3c; }
.action-btn { padding: 5px 10px; font-size: 0.8rem; border-radius: 3px; border: none; cursor: pointer; color: white; }
.action-btn.update { background-color: #1976d2; }
.action-btn.delete { background-color: #d32f2f; }
.action-btn.print { background-color: #333; }
.logs-table { width: 100%; border-collapse: collapse; background: <?php echo $cardBackground; ?>; border-radius: 10px; overflow: hidden; border: 1px solid #3c3c3c; }
.logs-table th, .logs-table td { padding: 12px; text-align: left; border-bottom: 1px solid #3c3c3c; color: <?php echo $textColor; ?>; font-size: 0.9rem; }
.logs-table th { background-color: <?php echo $navbarColor; ?>; color: white; }
.login-badge { padding: 3px 8px; border-radius: 3px; font-size: 0.8rem; }
.login-badge.login { background-color: #4caf50; color: white; }
.login-badge.logout { background-color: #f44336; color: white; }
.login-badge.action { background-color: #2196f3; color: white; }
@media print {
body { background: white !important; color: black !important; font-size: 12pt; }
header, footer, .ai-chatbot, .settings-dropdown, .mobile-menu-btn, .btn, .nav-links, .logo, .page-actions { display: none !important; }
.container { width: 100%; max-width: 100%; padding: 0; margin: 0; }
.product-card, .order-card, .cart-table, .admin-dashboard, .user-auth-box { border: 1px solid #ccc !important; background: white !important; color: black !important; box-shadow: none !important; break-inside: avoid; margin-bottom: 20px; }
.cart-table th { background-color: #eee !important; color: black !important; -webkit-print-color-adjust: exact; }
h1, h2, h3 { color: black !important; border-bottom: 1px solid #ccc; padding-bottom: 10px; }
a { text-decoration: none; color: black; }
img { max-width: 100%; -webkit-print-color-adjust: exact; }
.alert { border: 1px solid #ccc; background: white !important; color: black !important; }
}
@media (max-width: 768px) {
.mobile-menu-btn { display: block; }
.nav-links { position: absolute; top: 70px; left: 0; right: 0; background: <?php echo $cardBackground; ?>; flex-direction: column; padding: 20px; display: none; }
.nav-links.active { display: flex; }
.products-grid { grid-template-columns: 1fr; }
.page-actions { flex-direction: column; }
.action-btn { width: 100%; text-align: center; }
.logs-table { font-size: 0.8rem; }
.logs-table th, .logs-table td { padding: 8px; }
}
</style>
</head>
<body>
<header>
<div class="container">
<nav class="navbar">
<a href="index.php?page=home" class="logo">Elisa<span>Pharmacy</span></a>
<div class="mobile-menu-btn" id="menuToggle">☰</div>
<ul class="nav-links" id="navLinks">
<li><a href="index.php?page=home">Home</a></li>
<li><a href="index.php?page=products">Products</a></li>
<li><a href="index.php?page=services">Services</a></li>
<li><a href="index.php?page=cart" class="cart-icon">🛒 Cart <?php if ($cartCount > 0): ?><span class="cart-count"><?php echo $cartCount; ?></span><?php endif; ?></a></li>
<li><a href="index.php?page=orders">My Orders</a></li>
<li><a href="index.php?page=contact">Contact</a></li>
<li><button onclick="window.print()" class="btn btn-small" style="padding: 5px 10px;">🖨️ Print</button></li>
<?php if ($isUserLoggedIn): ?>
<li><a href="#" style="color: #4fc3f7;">👤 <?php echo htmlspecialchars($userName); ?></a></li>
<li><a href="index.php?action=user_logout" style="color: #d32f2f;">Logout</a></li>
<?php else: ?>
<li><a href="index.php?page=login" class="btn btn-small btn-login">Login</a></li>
<?php endif; ?>
<?php if ($isAdmin): ?>
<li><a href="index.php?page=admin_dashboard" style="color: #ff9800;">⚙️ Admin</a></li>
<li><a href="index.php?page=admin_logs" style="color: #4fc3f7;">📋 Logs</a></li>
<li><a href="index.php?action=admin_logout" style="color: #d32f2f;">Admin Logout</a></li>
<?php else: ?>
<li><a href="index.php?page=admin">Admin</a></li>
<?php endif; ?>
<li class="settings-dropdown">
<button class="settings-btn" id="settingsToggle">🎨 Theme</button>
<div class="settings-menu" id="settingsMenu">
<form method="POST" action="index.php">
<div class="color-section">
<h4>Background</h4>
<div class="color-options">
<div class="color-btn" style="background:#1e1e1e" onclick="setTheme('#1e1e1e','#2e7d32','#ffffff','#252526')"></div>
<div class="color-btn" style="background:#007acc" onclick="setTheme('#007acc','#ffffff','#ffffff','#005a9e')"></div>
<div class="color-btn" style="background:#f9f9f9" onclick="setTheme('#f9f9f9','#2e7d32','#333333','#ffffff')"></div>
<div class="color-btn" style="background:#e8f5e9" onclick="setTheme('#e8f5e9','#2e7d32','#333333','#ffffff')"></div>
<input type="color" id="customBgColor" value="#1e1e1e" style="width:30px;height:30px;border:none;cursor:pointer;" onchange="setCustomTheme(this.value)">
</div>
</div>
<div class="color-section">
<h4>Accent Color</h4>
<div class="color-options">
<div class="color-btn" style="background:#2e7d32" onclick="setAccent('#2e7d32')"></div>
<div class="color-btn" style="background:#1976d2" onclick="setAccent('#1976d2')"></div>
<div class="color-btn" style="background:#d32f2f" onclick="setAccent('#d32f2f')"></div>
<input type="color" id="customAccentColor" value="#2e7d32" style="width:30px;height:30px;border:none;cursor:pointer;" onchange="setCustomAccent(this.value)">
</div>
</div>
<input type="hidden" name="set_theme" value="1">
<input type="hidden" name="bg_color" id="bgColorInput" value="<?php echo $siteBackground; ?>">
<input type="hidden" name="nav_color" id="navColorInput" value="<?php echo $navbarColor; ?>">
<input type="hidden" name="text_color" id="textColorInput" value="<?php echo $textColor; ?>">
<input type="hidden" name="card_background" id="cardBgInput" value="<?php echo $cardBackground; ?>">
</form>
</div>
</li>
</ul>
</nav>
</div>
</header>
<div class="container">
<?php if ($successMessage): ?><div class="alert alert-success"><?php echo $successMessage; ?></div><?php endif; ?>
<?php if ($errorMessage): ?><div class="alert alert-error"><?php echo $errorMessage; ?></div><?php endif; ?>
<?php if ($adminSuccess): ?><div class="alert alert-success"><?php echo $adminSuccess; ?></div><?php endif; ?>
<?php if ($adminError): ?><div class="alert alert-error"><?php echo $adminError; ?></div><?php endif; ?>
<?php if ($userError): ?><div class="alert alert-error"><?php echo $userError; ?></div><?php endif; ?>
</div>
<main>
<?php if ($page == 'home'): ?>
<section class="hero"><div class="container"><h1>Your Health, Our Priority</h1><p>Elisa Pharmacy provides trusted, affordable, and high-quality medications.</p><a href="index.php?page=products" class="btn">Shop Now</a></div></section>
<section><div class="container"><h2>Featured Products</h2><div class="products-grid"><?php foreach (array_slice($products, 0, 4) as $product): ?>
<div class="product-card">
<div class="product-image"><img src="https://via.placeholder.com/150?text=<?php echo urlencode($product['name']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>"></div>
<h4><?php echo htmlspecialchars($product['name']); ?></h4>
<p>$<?php echo number_format($product['price'], 2); ?></p>
<?php if ($isUserLoggedIn): ?>
<form method="POST"><input type="hidden" name="product_id" value="<?php echo $product['id']; ?>"><input type="number" name="quantity" value="1" min="1" class="quantity-input"><button type="submit" name="add_to_cart" class="btn">Add to Cart</button></form>
<?php else: ?>
<a href="index.php?page=login" class="btn btn-login">Login to Purchase</a>
<?php endif; ?>
</div>
<?php endforeach; ?></div></div></section>
<?php elseif ($page == 'products'): ?>
<div class="container">
<div class="page-actions">
<?php if ($isAdmin): ?>
<button class="action-btn update" onclick="document.getElementById('adminProductModal').style.display='flex'">➕ Add Product</button>
<?php endif; ?>
<?php if ($cartCount > 0): ?>
<a href="index.php?page=cart" class="action-btn update">🛒 Manage Cart</a>
<form method="POST" style="display:inline;"><button type="submit" name="clear_cart" class="action-btn delete" onclick="return confirm('Clear entire cart?')">🗑️ Clear Cart</button></form>
<?php endif; ?>
</div>
</div>
<section><div class="container"><h2>All Products</h2><div class="products-grid"><?php foreach ($products as $product): ?>
<div class="product-card">
<div class="product-image"><img src="https://via.placeholder.com/150?text=<?php echo urlencode($product['name']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>"></div>
<h4><?php echo htmlspecialchars($product['name']); ?></h4>
<p>$<?php echo number_format($product['price'], 2); ?></p>
<?php if ($isAdmin): ?>
<div class="product-actions">
<button class="btn btn-small btn-warning" onclick="editProduct(<?php echo $product['id']; ?>, '<?php echo htmlspecialchars($product['name'], ENT_QUOTES); ?>', <?php echo $product['price']; ?>, <?php echo $product['stock']; ?>)">✏️ Edit</button>
<form method="POST" style="display:inline;"><input type="hidden" name="product_id" value="<?php echo $product['id']; ?>"><button type="submit" name="delete_product" class="btn btn-small btn-danger" onclick="return confirm('Delete this product?')">🗑️ Delete</button></form>
</div>
<?php elseif (isset($cartMap[$product['id']])): ?>
<div class="product-actions">
<span style="color:#4fc3f7;font-size:0.9rem;">In Cart (<?php echo $cartMap[$product['id']]['quantity']; ?>)</span>
<form method="POST" style="display:inline;"><input type="hidden" name="cart_id" value="<?php echo $cartMap[$product['id']]['id']; ?>"><button type="submit" name="remove_from_cart" class="btn btn-small btn-danger">🗑️ Remove</button></form>
</div>
<?php else: ?>
<form method="POST"><input type="hidden" name="product_id" value="<?php echo $product['id']; ?>"><input type="number" name="quantity" value="1" min="1" class="quantity-input"><button type="submit" name="add_to_cart" class="btn">Add to Cart</button></form>
<?php endif; ?>
</div>
<?php endforeach; ?></div></div></section>
<?php elseif ($page == 'services'): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print Page</button>
<button class="action-btn update" onclick="alert('No editable content on this page')">⚙️ Options</button>
</div>
</div>
<section><div class="container"><h2>Our Services</h2><div class="services-grid">
<div class="service-card"><h3>℞ Prescription Refills</h3><p>Easy online refills.</p></div>
<div class="service-card"><h3>🚚 Free Delivery</h3><p>On orders over $30.</p></div>
<div class="service-card"><h3>👨‍⚕️ Consultation</h3><p>Free pharmacist advice.</p></div>
<div class="service-card"><h3>💉 Vaccinations</h3><p>Available at our clinic.</p></div>
</div></div></section>
<?php elseif ($page == 'cart'): ?>
<div class="container">
<div class="page-actions">
<form method="POST" style="display:inline;"><button type="submit" name="clear_cart" class="action-btn delete" onclick="return confirm('Clear entire cart?')">🗑️ Clear All</button></form>
<button class="action-btn print" onclick="window.print()">🖨️ Print Cart</button>
</div>
</div>
<section><div class="container"><h2>Shopping Cart</h2>
<?php if (empty($cartItems)): ?>
<div class="empty-cart"><h3>🛒 Your cart is empty</h3><p>Add some products!</p><a href="index.php?page=products" class="btn">Browse Products</a></div>
<?php else: ?>
<form id="updateForm" method="POST">
    <table class="cart-table">
        <thead>
            <tr>
                <th>Product</th>
                <th>Price</th>
                <th>Quantity</th>
                <th>Total</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($cartItems as $item): ?>
            <tr>
                <td><?php echo htmlspecialchars($item['name']); ?></td>
                <td>$<?php echo number_format($item['price'], 2); ?></td>
                <td>
                    <input type="number" name="quantities[<?php echo $item['id']; ?>]" value="<?php echo $item['quantity']; ?>" min="1" max="<?php echo $item['stock']; ?>" class="quantity-input" form="updateForm">
                </td>
                <td>$<?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
                <td>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="cart_id" value="<?php echo $item['id']; ?>">
                        <button type="submit" name="remove_from_cart" class="btn btn-danger btn-small">🗑️</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <button type="submit" name="update_cart" id="updateCartBtn" class="btn" style="margin-top:20px;" onclick="this.textContent='Updating...'; setTimeout(()=>this.textContent='💾 Update Cart', 1000);">💾 Update Cart</button>
</form>
<p style="margin-top:20px;"><strong>Total: $<?php echo number_format($cartTotal, 2); ?></strong></p>
<a href="index.php?page=checkout" class="btn">Proceed to Checkout</a>
<?php endif; ?></div></section>
<?php elseif ($page == 'checkout'): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print Summary</button>
<a href="index.php?page=cart" class="action-btn update">✏️ Edit Cart</a>
</div>
</div>
<section><div class="container"><h2>Checkout</h2>
<?php if (empty($cartItems)): ?>
<div class="empty-cart"><h3>🛒 Your cart is empty</h3><p>Add products before checkout!</p><a href="index.php?page=products" class="btn">Browse Products</a></div>
<?php else: ?>
<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 30px;">
<div>
<h3>Customer Information</h3>
<form method="POST" class="checkout-form" style="background:<?php echo $cardBackground; ?>;padding:30px;border-radius:10px;border:1px solid #3c3c3c;">
<div class="form-group"><label>Full Name *</label><input type="text" name="customer_name" required value="<?php echo $isUserLoggedIn ? htmlspecialchars($userName) : ''; ?>"></div>
<div class="form-group"><label>Email *</label><input type="email" name="customer_email" required value="<?php echo $isUserLoggedIn ? htmlspecialchars($userEmail) : ''; ?>"></div>
<div class="form-group"><label>Phone *</label><input type="tel" name="customer_phone" required></div>
<div class="form-group"><label>Address *</label><textarea name="customer_address" required></textarea></div>
<button type="submit" name="place_order" class="btn" style="width:100%;padding:15px;font-size:1.1rem;">Place Order</button>
</form>
</div>
<div>
<h3>Order Summary</h3>
<div style="background:<?php echo $cardBackground; ?>;padding:20px;border-radius:10px;border:1px solid #3c3c3c;">
<?php foreach ($cartItems as $item): ?>
<div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid #3c3c3c;color:<?php echo $textColor; ?>;">
<span><?php echo htmlspecialchars($item['name']); ?> × <?php echo $item['quantity']; ?></span>
<span>$<?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
</div>
<?php endforeach; ?>
<div style="display:flex;justify-content:space-between;padding:10px 0;font-weight:bold;color:<?php echo $navbarColor; ?>;">
<span>Total:</span><span>$<?php echo number_format($cartTotal, 2); ?></span>
</div>
</div>
</div>
</div>
<?php endif; ?></div></section>
<?php elseif ($page == 'orders'): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print Orders</button>
</div>
</div>
<section><div class="container"><h2>My Orders</h2>
<?php
$orders = getOrders($pdo, $cartSessionId, $userEmail);
if (empty($orders)): ?>
<div class="empty-cart"><h3>📦 No orders yet</h3><p>Place your first order!</p><a href="index.php?page=products" class="btn">Shop Now</a></div>
<?php else: ?><?php foreach ($orders as $order): ?>
<div class="order-card">
<div style="display:flex;justify-content:space-between;align-items:center;">
<div>
<h3>Order #<?php echo $order['id']; ?></h3>
<p>Total: $<?php echo number_format($order['total_amount'], 2); ?></p>
<p>Status: <?php echo ucfirst($order['status']); ?></p>
<p>Date: <?php echo date('M d, Y', strtotime($order['created_at'])); ?></p>
</div>
<?php if ($order['status'] == 'pending' || $order['status'] == 'completed'): ?>
<form method="POST" onsubmit="return confirm('Cancel this order?');">
<input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
<button type="submit" name="cancel_order" class="btn btn-small btn-danger">🚫 Cancel</button>
</form>
<?php endif; ?>
</div>
</div>
<?php endforeach; ?><?php endif; ?></div></section>
<?php elseif ($page == 'login'): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn update" onclick="document.querySelector('form').reset()">🔄 Reset Form</button>
<button class="action-btn print" onclick="window.print()">🖨️ Print</button>
</div>
</div>
<section><div class="container"><div class="user-auth-box">
<h2 style="text-align:center;">🔐 Login</h2>
<p style="text-align:center;color:#666;margin-bottom:20px;">Shyiramo email iyo ariyo yose</p>
<form method="POST" action="index.php?action=user_login">
<div class="form-group"><label>Name (Optional)</label><input type="text" name="name" placeholder="Your name"></div>
<div class="form-group"><label>Email *</label><input type="email" name="email" required placeholder="any@email.com"></div>
<div class="form-group"><label>Password *</label><input type="password" name="password" required placeholder="Any password"></div>
<button type="submit" class="btn" style="width:100%;">Login</button>
</form>
</div></div></section>
<?php elseif ($page == 'admin'): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn update" onclick="document.querySelector('form').reset()">🔄 Reset Form</button>
</div>
</div>
<section><div class="container"><div class="admin-login-box">
<h2 style="text-align:center;">🔐 Admin Login</h2>
<form method="POST" action="index.php?action=admin_login">
<div class="form-group"><label>Username</label><input type="text" name="username" required></div>
<div class="form-group"><label>Password</label><input type="password" name="password" required></div>
<button type="submit" class="btn" style="width:100%;">Login</button>
</form>
<p style="text-align:center;margin-top:15px;color:#666;">Default: admin / admin123</p>
</div></div></section>
<?php elseif ($page == 'admin_dashboard' && $isAdmin): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print Dashboard</button>
</div>
</div>
<section><div class="container"><div class="admin-dashboard">
<h2>📊 Admin Dashboard</h2>
<p>Welcome, <?php echo htmlspecialchars($_SESSION['admin_username']); ?>!</p>
<a href="index.php?page=admin_products" class="btn">Manage Products</a>
<a href="index.php?page=admin_orders" class="btn">View Orders</a>
<a href="index.php?page=admin_logs" class="btn">View Activity Logs</a>
</div></div></section>
<?php elseif ($page == 'admin_products' && $isAdmin): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print List</button>
</div>
</div>
<section><div class="container"><div class="admin-dashboard">
<h2>📦 Manage Products</h2>
<form method="POST">
<div class="form-group"><label>Product Name</label><input type="text" name="name" required></div>
<div class="form-group"><label>Description</label><textarea name="description"></textarea></div>
<div class="form-group"><label>Price</label><input type="number" step="0.01" name="price" required></div>
<div class="form-group"><label>Category</label><input type="text" name="category" value="General"></div>
<div class="form-group"><label>Stock</label><input type="number" name="stock" required></div>
<button type="submit" name="add_product" class="btn">➕ Add Product</button>
</form>
<h3 style="margin-top:30px;">Existing Products</h3>
<?php foreach ($products as $product): ?>
<div style="background:<?php echo $cardBackground; ?>;padding:10px;margin:10px 0;border-radius:5px;display:flex;justify-content:space-between;align-items:center;">
<span><?php echo htmlspecialchars($product['name']); ?> - $<?php echo $product['price']; ?></span>
<div>
<button class="btn btn-small btn-warning" onclick="editProduct(<?php echo $product['id']; ?>, '<?php echo htmlspecialchars($product['name'], ENT_QUOTES); ?>', <?php echo $product['price']; ?>, <?php echo $product['stock']; ?>)">✏️</button>
<form method="POST" style="display:inline;"><input type="hidden" name="product_id" value="<?php echo $product['id']; ?>"><button type="submit" name="delete_product" class="btn btn-small btn-danger" onclick="return confirm('Delete?')">🗑️</button></form>
</div>
</div>
<?php endforeach; ?>
</div></div></section>
<?php elseif ($page == 'admin_orders' && $isAdmin): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print Orders</button>
</div>
</div>
<section><div class="container"><div class="admin-dashboard">
<h2>📋 Manage Orders</h2>
<?php $allOrders = $pdo->query("SELECT * FROM orders ORDER BY created_at DESC")->fetchAll(); ?>
<?php foreach ($allOrders as $order): ?>
<div style="background:<?php echo $cardBackground; ?>;padding:15px;margin-bottom:10px;border-radius:5px;display:flex;justify-content:space-between;align-items:center;">
<div>Order #<?php echo $order['id']; ?> - $<?php echo number_format($order['total_amount'], 2); ?> - <?php echo ucfirst($order['status']); ?></div>
<div>
<form method="POST" style="display:inline;">
<input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
<select name="status" style="padding:5px;"><option value="pending">Pending</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select>
<button type="submit" name="update_order" class="btn btn-small btn-warning">💾</button>
</form>
<form method="POST" style="display:inline;">
<input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
<button type="submit" name="delete_order" class="btn btn-small btn-danger" onclick="return confirm('Delete Order?')">🗑️</button>
</form>
</div>
</div>
<?php endforeach; ?>
</div></div></section>
<?php elseif ($page == 'admin_logs' && $isAdmin): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn print" onclick="window.print()">🖨️ Print Logs</button>
<form method="GET" style="display:inline;">
<input type="hidden" name="page" value="admin_logs">
<select name="filter" style="padding:5px;" onchange="this.form.submit()">
<option value="">All Activities</option>
<option value="login" <?php echo (isset($_GET['filter']) && $_GET['filter'] == 'login') ? 'selected' : ''; ?>>Logins Only</option>
<option value="logout" <?php echo (isset($_GET['filter']) && $_GET['filter'] == 'logout') ? 'selected' : ''; ?>>Logouts Only</option>
<option value="admin" <?php echo (isset($_GET['filter']) && $_GET['filter'] == 'admin') ? 'selected' : ''; ?>>Admin Only</option>
<option value="user" <?php echo (isset($_GET['filter']) && $_GET['filter'] == 'user') ? 'selected' : ''; ?>>User Only</option>
</select>
</form>
</div>
</div>
<section><div class="container"><div class="admin-dashboard">
<h2>📋 Activity Logs</h2>
<p style="margin-bottom:20px;color:<?php echo $textColor; ?>;">Track all login/logout activities and admin actions</p>
<?php
$filter = isset($_GET['filter']) ? $_GET['filter'] : '';
if ($filter == 'login') {
$logs = $pdo->query("SELECT * FROM activity_logs WHERE action = 'login' ORDER BY created_at DESC LIMIT 100")->fetchAll();
} elseif ($filter == 'logout') {
$logs = $pdo->query("SELECT * FROM activity_logs WHERE action = 'logout' ORDER BY created_at DESC LIMIT 100")->fetchAll();
} elseif ($filter == 'admin') {
$logs = $pdo->query("SELECT * FROM activity_logs WHERE user_type = 'admin' ORDER BY created_at DESC LIMIT 100")->fetchAll();
} elseif ($filter == 'user') {
$logs = $pdo->query("SELECT * FROM activity_logs WHERE user_type = 'user' ORDER BY created_at DESC LIMIT 100")->fetchAll();
} else {
$logs = $pdo->query("SELECT * FROM activity_logs ORDER BY created_at DESC LIMIT 100")->fetchAll();
}
?>
<?php if (empty($logs)): ?>
<div class="empty-cart"><h3>📭 No logs found</h3><p>Activity logs will appear here</p></div>
<?php else: ?>
<table class="logs-table">
<thead>
<tr>
<th>ID</th>
<th>Type</th>
<th>User</th>
<th>Email</th>
<th>Action</th>
<th>IP Address</th>
<th>Time</th>
</tr>
</thead>
<tbody>
<?php foreach ($logs as $log): ?>
<tr>
<td>#<?php echo $log['id']; ?></td>
<td><span style="color:<?php echo $log['user_type'] == 'admin' ? '#ff9800' : '#4fc3f7'; ?>;font-weight:bold;"><?php echo ucfirst($log['user_type']); ?></span></td>
<td><?php echo htmlspecialchars($log['user_name'] ?? 'N/A'); ?></td>
<td><?php echo htmlspecialchars($log['user_email'] ?? 'N/A'); ?></td>
<td><span class="login-badge <?php echo $log['action']; ?>"><?php echo ucfirst($log['action']); ?></span></td>
<td><?php echo htmlspecialchars($log['ip_address']); ?></td>
<td><?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</div></div></section>
<?php elseif ($page == 'contact'): ?>
<div class="container">
<div class="page-actions">
<button class="action-btn update" onclick="document.querySelector('form').reset()">🔄 Reset Form</button>
<button class="action-btn print" onclick="window.print()">🖨️ Print</button>
</div>
</div>
<section><div class="container"><h2>Contact Us</h2>
<form style="max-width:600px;margin:30px auto 0;">
<div class="form-group"><label>Name</label><input type="text" required></div>
<div class="form-group"><label>Email</label><input type="email" required></div>
<div class="form-group"><label>Message</label><textarea required></textarea></div>
<button type="submit" class="btn">Send</button>
</form></div></section>
<?php endif; ?>
</main>
<!-- ADMIN PRODUCT EDIT MODAL -->
<div id="adminProductModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:2000;justify-content:center;align-items:center;">
<div style="background:<?php echo $cardBackground; ?>;padding:30px;border-radius:10px;width:90%;max-width:500px;border:1px solid #3c3c3c;">
<h3>Edit Product</h3>
<form method="POST" id="editProductForm">
<input type="hidden" name="product_id" id="editProductId">
<div class="form-group"><label>Name</label><input type="text" name="name" id="editName" required></div>
<div class="form-group"><label>Price</label><input type="number" step="0.01" name="price" id="editPrice" required></div>
<div class="form-group"><label>Stock</label><input type="number" name="stock" id="editStock" required></div>
<div class="form-group"><label>Description</label><textarea name="description" id="editDesc"></textarea></div>
<div class="form-group"><label>Category</label><input type="text" name="category" id="editCat"></div>
<div style="display:flex;gap:10px;">
<button type="submit" name="update_product" class="btn">💾 Save</button>
<button type="button" class="btn btn-secondary" onclick="document.getElementById('adminProductModal').style.display='none'">Cancel</button>
</div>
</form>
</div>
</div>
<!-- AI CHATBOT -->
<div class="ai-chatbot">
<div class="chatbot-window" id="chatbotWindow">
<div class="chatbot-header"><h3>💊 Elisa AI</h3><button class="chatbot-close" onclick="toggleChatbot()">×</button></div>
<div class="chatbot-messages" id="chatMessages"><div class="chat-message bot">Hello! How can I help?</div></div>
<div class="chatbot-input"><input type="text" id="chatInput" placeholder="Type..." onkeypress="if(event.key==='Enter')sendMessage()"><button onclick="sendMessage()">Send</button></div>
</div>
<button class="chatbot-toggle" onclick="toggleChatbot()">💬</button>
</div>
<footer><div class="container"><p>© 2026 Elisa Pharmacy. All rights reserved.</p></div></footer>
<script>
document.getElementById('menuToggle')?.addEventListener('click', () => { document.getElementById('navLinks').classList.toggle('active'); });
const settingsToggle = document.getElementById('settingsToggle');
const settingsMenu = document.getElementById('settingsMenu');
if (settingsToggle && settingsMenu) {
settingsToggle.addEventListener('click', (e) => { e.preventDefault(); settingsMenu.classList.toggle('active'); });
document.addEventListener('click', (e) => { if (!e.target.closest('.settings-dropdown')) { settingsMenu.classList.remove('active'); } });
}
function setTheme(bg, nav, text, card) {
document.getElementById('bgColorInput').value = bg;
document.getElementById('navColorInput').value = nav;
document.getElementById('textColorInput').value = text;
document.getElementById('cardBgInput').value = card;
document.querySelector('.settings-menu form').submit();
}
function setAccent(color) { document.getElementById('navColorInput').value = color; document.querySelector('.settings-menu form').submit(); }
function setCustomTheme(color) { document.getElementById('bgColorInput').value = color; document.querySelector('.settings-menu form').submit(); }
function setCustomAccent(color) { document.getElementById('navColorInput').value = color; document.querySelector('.settings-menu form').submit(); }
function toggleChatbot() { document.getElementById('chatbotWindow').classList.toggle('active'); }
function sendMessage() {
const input = document.getElementById('chatInput');
const messages = document.getElementById('chatMessages');
const userMessage = input.value.trim();
if (userMessage) {
const userDiv = document.createElement('div');
userDiv.className = 'chat-message user';
userDiv.textContent = userMessage;
messages.appendChild(userDiv);
setTimeout(() => {
const botDiv = document.createElement('div');
botDiv.className = 'chat-message bot';
botDiv.textContent = getAIResponse(userMessage);
messages.appendChild(botDiv);
messages.scrollTop = messages.scrollHeight;
}, 500);
input.value = '';
messages.scrollTop = messages.scrollHeight;
}
}
function getAIResponse(message) {
const lowerMsg = message.toLowerCase();
if (lowerMsg.includes('price')) return "Products range from $4.99 to $29.99!";
if (lowerMsg.includes('delivery')) return "FREE delivery on orders over $30!";
if (lowerMsg.includes('checkout')) return "Fill in your details and click Place Order!";
if (lowerMsg.includes('orders')) return "Check 'My Orders' to see your order history!";
if (lowerMsg.includes('hello') || lowerMsg.includes('hi')) return "Hello! How can I help?";
return "Ask about products, prices, or delivery!";
}
function editProduct(id, name, price, stock) {
document.getElementById('editProductId').value = id;
document.getElementById('editName').value = name;
document.getElementById('editPrice').value = price;
document.getElementById('editStock').value = stock;
document.getElementById('adminProductModal').style.display = 'flex';
}
</script>
</body>
</html>