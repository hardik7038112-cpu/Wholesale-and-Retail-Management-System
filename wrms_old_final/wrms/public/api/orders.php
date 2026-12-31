<?php
require __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = require_login();

// build the order list in the same format script.js used (id, retailer, items, total, status, date)
function load_orders($where, $params) {
    $sql = "SELECT o.*, r.name AS retailer, r.email AS retailer_email, w.name AS wholesaler, i.invoice_no
            FROM orders o
            JOIN users r ON r.id = o.retailer_id
            JOIN users w ON w.id = o.wholesaler_id
            LEFT JOIN invoices i ON i.order_id = o.id
            $where ORDER BY o.id DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $orders = [];
    foreach ($rows as $r) {
        $itemStmt = db()->prepare("SELECT product_id, name, qty, price, original_price, discount FROM order_items WHERE order_id = ?");
        $itemStmt->execute([$r['id']]);
        $items = [];
        $subtotal = 0;
        foreach ($itemStmt->fetchAll() as $it) {
            $items[] = [
                'id' => (int)$it['product_id'],
                'name' => h($it['name']),
                'qty' => (int)$it['qty'],
                'price' => (float)$it['price'],                       // unit price charged (after discount)
                'originalPrice' => (float)($it['original_price'] ?? $it['price']),
                'discount' => (float)$it['discount'],
            ];
            $subtotal += (float)($it['original_price'] ?? $it['price']) * (int)$it['qty'];
        }
        $orders[] = [
            'dbId' => (int)$r['id'],
            'id' => 'ORD-' . (2000 + $r['id']),
            'retailer' => h($r['retailer']),
            'retailerEmail' => $r['retailer_email'],
            'wholesaler' => h($r['wholesaler']),
            'items' => $items,
            'subtotal' => round($subtotal, 2),                    // before discount
            'discountTotal' => round($subtotal - (float)$r['total'], 2),   // amount deducted
            'total' => (float)$r['total'],                        // what the retailer pays
            'status' => $r['status'],
            'date' => substr($r['created_at'], 0, 10),
            'invoice' => $r['invoice_no'],
        ];
    }
    return $orders;
}

// ---------- GET: each role sees its own orders ----------
if ($method === 'GET') {
    if ($user['role'] === 'retailer') {
        $list = load_orders("WHERE o.retailer_id = ?", [$user['id']]);
    } else {
        $list = load_orders("WHERE o.wholesaler_id = ?", [$user['id']]);
    }
    send(['ok' => true, 'orders' => $list]);
}

need_json();
$in = body();

// ---------- POST: retailer checks out the cart ----------
if ($method === 'POST') {
    if ($user['role'] !== 'retailer') fail('Only retailers can place orders.', 403);

    $items = $in['items'] ?? [];   // [{id: 1, qty: 2}, ...]
    if (!is_array($items) || count($items) === 0) fail('Your cart is empty.');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // group the cart by wholesaler, each wholesaler gets its own order
        $groups = [];
        foreach ($items as $it) {
            $pid = (int)($it['id'] ?? 0);
            $qty = (int)($it['qty'] ?? 0);
            if ($pid < 1 || $qty < 1) throw new Exception('Invalid item in cart.');

            $s = $pdo->prepare("SELECT * FROM products WHERE id = ?");
            $s->execute([$pid]);
            $p = $s->fetch();
            if (!$p) throw new Exception('A product in your cart no longer exists.');
            if ($p['stock'] < $qty) throw new Exception("Not enough stock for {$p['name']} (only {$p['stock']} left).");

            // price and discount come from the database, never from the browser
            $groups[$p['wholesaler_id']][] = ['p' => $p, 'qty' => $qty];
        }

        $created = [];
        foreach ($groups as $wholesalerId => $lines) {
            $total = 0;
            foreach ($lines as $l) $total += final_price($l['p']['price'], $l['p']['discount']) * $l['qty'];

            $pdo->prepare("INSERT INTO orders (retailer_id, wholesaler_id, total) VALUES (?, ?, ?)")
                ->execute([$user['id'], $wholesalerId, $total]);
            $orderId = (int)$pdo->lastInsertId();

            foreach ($lines as $l) {
                // price = what is charged per unit after the discount; the original price and the
                // discount percent are copied too, so the invoice can show the deduction later
                $pdo->prepare("INSERT INTO order_items (order_id, product_id, name, price, original_price, discount, qty) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$orderId, $l['p']['id'], $l['p']['name'],
                               final_price($l['p']['price'], $l['p']['discount']),
                               $l['p']['price'], $l['p']['discount'], $l['qty']]);
            }
            $created[] = 'ORD-' . (2000 + $orderId);
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fail($e->getMessage());
    }
    send(['ok' => true, 'orders' => $created], 201);
}

// ---------- PATCH: wholesaler approves / rejects ----------
if ($method === 'PATCH') {
    if ($user['role'] !== 'wholesaler') fail('You are not allowed to do that.', 403);

    $orderId = (int)($in['id'] ?? 0);
    $newStatus = $in['status'] ?? '';
    if (!in_array($newStatus, ['approved', 'rejected'])) fail('Status must be approved or rejected.');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // lock the order row so two clicks can't take stock twice
        $s = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
        $s->execute([$orderId]);
        $order = $s->fetch();
        if (!$order) throw new Exception('Order not found.');
        if ((int)$order['wholesaler_id'] !== $user['id']) {
            throw new Exception('This order belongs to another wholesaler.');
        }
        if ($order['status'] === $newStatus) throw new Exception('Order is already ' . $newStatus . '.');

        $itemsStmt = $pdo->prepare("SELECT product_id, qty FROM order_items WHERE order_id = ?");
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll();

        if ($newStatus === 'approved') {
            // take the stock out
            foreach ($items as $it) {
                if ($it['product_id'] === null) {
                    throw new Exception('A product in this order has been deleted, so the order cannot be approved. Reject it instead.');
                }
                $upd = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                $upd->execute([$it['qty'], $it['product_id'], $it['qty']]);
                if ($upd->rowCount() === 0) throw new Exception('Not enough stock to approve this order.');
            }
            // and make the invoice
            $pdo->prepare("INSERT INTO invoices (order_id, invoice_no, total) VALUES (?, ?, ?)")
                ->execute([$orderId, 'INV-' . (5000 + $orderId), $order['total']]);
        } elseif ($order['status'] === 'approved') {
            // an approved order is being rejected, so give the stock back
            foreach ($items as $it) {
                if ($it['product_id'] === null) continue;   // product was deleted, nothing to put back
                $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?")
                    ->execute([$it['qty'], $it['product_id']]);
            }
            $pdo->prepare("DELETE FROM invoices WHERE order_id = ?")->execute([$orderId]);
        }

        $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")->execute([$newStatus, $orderId]);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fail($e->getMessage());
    }
    send(['ok' => true]);
}

fail('Method not allowed.', 405);
