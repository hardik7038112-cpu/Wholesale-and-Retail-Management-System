<?php
require __DIR__ . '/db.php';

// An invoice is available only after the wholesaler approves the order.
$user = require_login();

$code = trim((string)($_GET['order'] ?? ''));
if (preg_match('/^ORD-(\d+)$/i', $code, $m)) {
    $orderId = (int)$m[1] - 2000;
} elseif (ctype_digit($code)) {
    // Also accept the internal numeric order ID for older/direct links.
    $orderId = (int)$code;
} else {
    http_response_code(400);
    exit('Invalid order number.');
}
if ($orderId < 1) {
    http_response_code(400);
    exit('Invalid order number.');
}

$pdo = db();
$stmt = $pdo->prepare("SELECT o.*, i.invoice_no, i.issued_at,
                              r.name AS retailer, r.location AS retailer_loc,
                              w.name AS wholesaler, w.location AS wholesaler_loc
                       FROM orders o
                       LEFT JOIN invoices i ON i.order_id = o.id
                       JOIN users r ON r.id = o.retailer_id
                       JOIN users w ON w.id = o.wholesaler_id
                       WHERE o.id = ?");
$stmt->execute([$orderId]);
$o = $stmt->fetch();

if (!$o) {
    http_response_code(404);
    exit('Order not found.');
}

// Retailers can open only their own invoices; wholesalers only invoices for orders they received.
$allowed = ($user['role'] === 'retailer' && (int)$o['retailer_id'] === (int)$user['id'])
    || ($user['role'] === 'wholesaler' && (int)$o['wholesaler_id'] === (int)$user['id']);
if (!$allowed) {
    http_response_code(403);
    exit('You are not allowed to view this invoice.');
}

if ($o['status'] !== 'approved') {
    http_response_code(409);
    exit('This order has not been approved yet. The invoice will be available after the wholesaler approves it.');
}

// Repair an approved order whose invoice record is missing, without creating duplicates.
if (empty($o['invoice_no'])) {
    $invoiceNo = 'INV-' . (5000 + $orderId);
    $create = $pdo->prepare("INSERT INTO invoices (order_id, invoice_no, total)
                             VALUES (?, ?, ?)
                             ON DUPLICATE KEY UPDATE invoice_no = VALUES(invoice_no)");
    $create->execute([$orderId, $invoiceNo, $o['total']]);

    $reload = $pdo->prepare("SELECT invoice_no, issued_at FROM invoices WHERE order_id = ?");
    $reload->execute([$orderId]);
    $invoice = $reload->fetch();
    $o['invoice_no'] = $invoice['invoice_no'] ?? $invoiceNo;
    $o['issued_at'] = $invoice['issued_at'] ?? date('Y-m-d H:i:s');
}

$itemsStmt = $pdo->prepare("SELECT name, price, original_price, discount, qty FROM order_items WHERE order_id = ?");
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

// subtotal = at the original prices, deducted = what the discounts took off, total = what is paid
$subtotal = 0.0;
foreach ($items as $it) {
    $orig = $it['original_price'] !== null ? (float)$it['original_price'] : (float)$it['price'];
    $subtotal += $orig * (int)$it['qty'];
}
$deducted = round($subtotal - (float)$o['total'], 2);

// h() already comes from db.php, so it is not declared again here
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice <?= h($o['invoice_no']) ?></title>
<style>
  body { font-family: Arial, sans-serif; max-width: 760px; margin: 30px auto; padding: 0 16px; color: #222; }
  h1 { color: #0b1f4b; margin-bottom: 4px; }
  .top { display: flex; justify-content: space-between; gap: 24px; margin-bottom: 30px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border-bottom: 1px solid #ddd; padding: 8px; text-align: left; }
  th { background: #f2f5fb; }
  .right { text-align: right; }
  .total { font-size: 18px; font-weight: bold; }
  .off { color: #15803d; font-weight: 600; }
  small { color: #15803d; }
  button { margin-top: 20px; padding: 8px 16px; cursor: pointer; }
  @media (max-width: 600px) { .top { flex-direction: column; } }
  @media print { button { display: none; } body { margin: 0 auto; } }
</style>
</head>
<body>
  <div class="top">
    <div>
      <h1>INVOICE</h1>
      <div><?= h($o['invoice_no']) ?></div>
      <div>Order: ORD-<?= 2000 + (int)$o['id'] ?></div>
      <div>Date: <?= h(substr((string)$o['issued_at'], 0, 10)) ?></div>
    </div>
    <div>
      <strong>From (Wholesaler)</strong><br>
      <?= h($o['wholesaler']) ?><br><?= h($o['wholesaler_loc']) ?><br><br>
      <strong>Bill to (Retailer)</strong><br>
      <?= h($o['retailer']) ?><br><?= h($o['retailer_loc']) ?>
    </div>
  </div>

  <table>
    <tr>
      <th>Item</th><th class="right">Original price</th><th class="right">Discount</th>
      <th class="right">Price after discount</th><th class="right">Qty</th><th class="right">Amount</th>
    </tr>
    <?php foreach ($items as $it):
      $orig = $it['original_price'] !== null ? (float)$it['original_price'] : (float)$it['price'];
      $disc = (float)$it['discount'];
      $qty  = (int)$it['qty'];
    ?>
      <tr>
        <td><?= h($it['name']) ?></td>
        <td class="right">Rs. <?= number_format($orig, 2) ?></td>
        <td class="right"><?php if ($disc > 0): ?><span class="off"><?= rtrim(rtrim(number_format($disc, 2), '0'), '.') ?>% off</span><br><small>- Rs. <?= number_format(($orig - (float)$it['price']) * $qty, 2) ?></small><?php else: ?>-<?php endif; ?></td>
        <td class="right">Rs. <?= number_format((float)$it['price'], 2) ?></td>
        <td class="right"><?= $qty ?></td>
        <td class="right">Rs. <?= number_format((float)$it['price'] * $qty, 2) ?></td>
      </tr>
    <?php endforeach; ?>
    <tr><td colspan="5" class="right">Subtotal (before discount)</td><td class="right">Rs. <?= number_format($subtotal, 2) ?></td></tr>
    <tr><td colspan="5" class="right off">Discount deducted</td><td class="right off">- Rs. <?= number_format($deducted, 2) ?></td></tr>
    <tr><td colspan="5" class="right total">Total to pay</td><td class="right total">Rs. <?= number_format((float)$o['total'], 2) ?></td></tr>
  </table>

  <button type="button" onclick="window.print()">Print / Save as PDF</button>
</body>
</html>
