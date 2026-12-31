<?php
require __DIR__ . '/db.php';

$user = require_login(['retailer']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = db()->prepare(PRODUCT_SELECT . " JOIN recently_viewed rv ON rv.product_id = p.id
                          WHERE rv.user_id = ? ORDER BY rv.viewed_at DESC LIMIT 8");
    $stmt->execute([$user['id']]);
    send(['ok' => true, 'products' => array_map('product_row', $stmt->fetchAll())]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    need_json();
    $pid = (int)(body()['product_id'] ?? 0);
    try {
        // if it's already there, just bump the time
        db()->prepare("INSERT INTO recently_viewed (user_id, product_id) VALUES (?, ?)
                       ON DUPLICATE KEY UPDATE viewed_at = CURRENT_TIMESTAMP")
            ->execute([$user['id'], $pid]);
    } catch (PDOException $e) {
        fail('Product not found.', 404);
    }
    send(['ok' => true]);
}

fail('Method not allowed.', 405);
