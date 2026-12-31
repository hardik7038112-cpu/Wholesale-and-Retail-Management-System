<?php
require __DIR__ . '/db.php';

$user = require_login(['retailer']);

// the wishlist of this retailer, only products that still exist, as a list of ids
function wishlist_ids($userId) {
    $stmt = db()->prepare("SELECT w.product_id FROM wishlist w JOIN products p ON p.id = w.product_id
                           WHERE w.user_id = ? ORDER BY w.product_id");
    $stmt->execute([$userId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    send(['ok' => true, 'wishlist' => wishlist_ids($user['id'])]);
}

// POST {product_id, wished: true|false} adds or removes it (safe to repeat).
// Without "wished" it toggles. The answer always contains the full saved list,
// so the browser can copy exactly what the database has.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    need_json();
    $in = body();
    $pid = (int)($in['product_id'] ?? 0);
    if ($pid < 1) fail('Product not found.', 404);

    $exists = db()->prepare("SELECT 1 FROM wishlist WHERE user_id = ? AND product_id = ?");
    $exists->execute([$user['id'], $pid]);
    $isThere = (bool)$exists->fetch();

    $wantAdd = array_key_exists('wished', $in) ? filter_var($in['wished'], FILTER_VALIDATE_BOOLEAN) : !$isThere;

    if ($wantAdd) {
        $product = db()->prepare("SELECT 1 FROM products WHERE id = ?");
        $product->execute([$pid]);
        if (!$product->fetch()) fail('This product is no longer available.', 404);
        db()->prepare("INSERT IGNORE INTO wishlist (user_id, product_id) VALUES (?, ?)")->execute([$user['id'], $pid]);
    } else {
        db()->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_id = ?")->execute([$user['id'], $pid]);
    }
    send(['ok' => true, 'added' => $wantAdd, 'wishlist' => wishlist_ids($user['id'])]);
}

fail('Method not allowed.', 405);
