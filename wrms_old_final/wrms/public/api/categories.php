<?php
require __DIR__ . '/db.php';

// list of categories, used by the products page and the add product form
// (new categories are created by products.php together with the product)
$rows = db()->query("SELECT slug, label FROM categories ORDER BY id")->fetchAll();
foreach ($rows as &$r) $r['label'] = h($r['label']);
send(['ok' => true, 'categories' => $rows]);
