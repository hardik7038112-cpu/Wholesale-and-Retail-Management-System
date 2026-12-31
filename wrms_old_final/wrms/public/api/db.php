<?php
// shared stuff for every api file: db connection, session, small helpers

$dbHost = getenv('DB_HOST') ?: 'db';
$dbName = getenv('DB_NAME') ?: 'wrms';
$dbUser = getenv('DB_USER') ?: 'wrms_user';
$dbPass = getenv('DB_PASS') ?: 'wrms_pass';

session_start();

function db() {
    global $dbHost, $dbName, $dbUser, $dbPass;
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function send($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail($message, $code = 400) {
    send(['ok' => false, 'message' => $message], $code);
}

// reads the json body that fetch() sends
function body() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// POST/PUT/DELETE must be json, a plain html form can't send that
// so other websites can't make the browser post to us (basic CSRF protection)
function need_json() {
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') === false) {
        fail('Content-Type must be application/json', 415);
    }
}

// the one and only wholesaler account
const WHOLESALER_EMAIL = 'hardikshrestha10@gmail.com';

// the logged in user, re-checked against the database every time: a retailer whose account
// is not (or no longer) approved by the wholesaler is logged out straight away
function current_user() {
    $u = $_SESSION['user'] ?? null;
    if (!$u) return null;

    // if the password was changed on another device, this older login stops working
    $stmt = db()->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$u['id']]);
    $hash = $stmt->fetchColumn();
    if ($hash === false || (isset($_SESSION['pw']) && $_SESSION['pw'] !== password_mark($hash))) {
        $_SESSION = [];
        return null;
    }
    if ($u['role'] === 'retailer') {
        $stmt = db()->prepare("SELECT status FROM users WHERE id = ? AND role = 'retailer'");
        $stmt->execute([$u['id']]);
        $status = $stmt->fetchColumn();
        if ($status !== 'approved') {
            $_SESSION = [];
            return null;
        }
    }
    return $u;
}

// short fingerprint of the stored password hash, kept in the session
function password_mark($hash) {
    return substr(hash('sha256', $hash), 0, 16);
}

// $roles = list of roles that are allowed, empty = any logged in user
function require_login($roles = []) {
    $user = current_user();
    if (!$user) fail('Please login to continue.', 401);
    if ($roles && !in_array($user['role'], $roles)) fail('You are not allowed to do that.', 403);
    return $user;
}

// the pages put these texts straight into html, so special characters are escaped here
// (otherwise a product called <script>... would run in the retailer's browser)
function h($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// price after a percent discount, rounded to 2 decimals (the one place this is calculated)
function final_price($price, $discountPercent) {
    $d = max(0, min(100, (float)$discountPercent));
    return round((float)$price * (1 - $d / 100), 2);
}

// Older databases don't have the discount columns yet. This adds them one time, automatically,
// so an existing install keeps working without wiping the data. It does nothing afterwards.
function ensure_discount_columns() {
    if (!empty($_SESSION['discount_schema_ok'])) return;
    $pdo = db();
    $has = function ($table, $col) use ($pdo) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $s->execute([$table, $col]);
        return (int)$s->fetchColumn() > 0;
    };
    if (!$has('products', 'discount'))
        $pdo->exec("ALTER TABLE products ADD COLUMN discount DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER price");
    if (!$has('order_items', 'original_price'))
        $pdo->exec("ALTER TABLE order_items ADD COLUMN original_price DECIMAL(12,2) NULL AFTER price");
    if (!$has('order_items', 'discount'))
        $pdo->exec("ALTER TABLE order_items ADD COLUMN discount DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER original_price");
    $_SESSION['discount_schema_ok'] = true;
}

// turn a db row into the shape the frontend already uses
function product_row($r) {
    $disc = (float)($r['discount'] ?? 0);
    $final = final_price($r['price'], $disc);
    return [
        'id' => (int)$r['id'],
        'name' => h($r['name']),
        'cat' => $r['cat'],
        'catName' => h($r['cat_label']),
        'price' => (float)$r['price'],                      // original price
        'discount' => $disc,                                // discount percent
        'finalPrice' => $final,                             // price after the discount
        'saved' => round((float)$r['price'] - $final, 2),   // amount deducted per unit
        'stock' => (int)$r['stock'],
        'icon' => $r['icon'],
        'image' => $r['image'],
        'wholesaler' => isset($r['wholesaler']) ? h($r['wholesaler']) : null,
    ];
}

const PRODUCT_SELECT = "SELECT p.id, p.name, p.price, p.discount, p.stock, p.icon, p.image, c.slug AS cat, c.label AS cat_label, u.name AS wholesaler
                        FROM products p
                        JOIN categories c ON c.id = p.category_id
                        JOIN users u ON u.id = p.wholesaler_id";

set_exception_handler(function ($e) {
    error_log($e->getMessage());
    fail('Server error, please try again.', 500);
});

ensure_discount_columns();
