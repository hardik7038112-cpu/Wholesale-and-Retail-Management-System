<?php
require __DIR__ . '/db.php';

// only wholesalers can use this file (used by the account approvals table on the wholesaler dashboard)
$user = require_login(['wholesaler']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // ?role=retailer (there is only one wholesaler, so only retailers are managed here)
    $role = $_GET['role'] ?? '';
    if ($role) {
        if ($role !== 'retailer') send(['ok' => true, 'users' => []]);
        $stmt = db()->prepare("SELECT u.id, u.name, u.email, u.location, u.business_cat, u.status, u.created_at,
                                 (SELECT COUNT(*) FROM products p WHERE p.wholesaler_id = u.id) AS products,
                                 (SELECT COUNT(*) FROM orders o WHERE o.retailer_id = u.id) AS orders
                               FROM users u WHERE u.role = ? ORDER BY u.id");
        $stmt->execute([$role]);
        $users = $stmt->fetchAll();
        foreach ($users as &$u) {
            $u['name'] = h($u['name']);
            $u['email'] = h($u['email']);
            $u['location'] = h($u['location']);
            $u['business_cat'] = h($u['business_cat']);
        }
        send(['ok' => true, 'users' => $users]);
    }

    // no role given -> overview numbers
    $db = db();
    send(['ok' => true, 'stats' => [
        'wholesalers' => (int)$db->query("SELECT COUNT(*) FROM users WHERE role='wholesaler'")->fetchColumn(),
        'retailers'   => (int)$db->query("SELECT COUNT(*) FROM users WHERE role='retailer'")->fetchColumn(),
        'products'    => (int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn(),
        'orders'      => (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn(),
        'pending'     => (int)$db->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn(),
    ]]);
}

if ($method === 'PATCH') {
    need_json();
    $in = body();
    $id = (int)($in['id'] ?? 0);
    $status = $in['status'] ?? '';
    if (!in_array($status, ['approved', 'rejected', 'pending'])) fail('Bad status.');

    // don't let a wholesaler lock their own account
    if ($id === $user['id']) fail("You can't change your own account.");

    $stmt = db()->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'retailer'");
    $stmt->execute([$status, $id]);
    send(['ok' => true]);
}

fail('Method not allowed.', 405);
