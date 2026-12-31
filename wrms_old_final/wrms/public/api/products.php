<?php
require __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];

// ---------- GET: anyone can browse ----------
if ($method === 'GET') {
    $sql = PRODUCT_SELECT . " WHERE 1=1";
    $params = [];

    if (!empty($_GET['cat']) && $_GET['cat'] !== 'all') {
        $sql .= " AND c.slug = ?";
        $params[] = $_GET['cat'];
    }
    if (!empty($_GET['q'])) {
        $sql .= " AND p.name LIKE ?";
        $params[] = '%' . $_GET['q'] . '%';
    }
    // ?mine=1 -> only the logged in wholesaler's products
    if (!empty($_GET['mine'])) {
        $user = require_login(['wholesaler']);
        $sql .= " AND p.wholesaler_id = ?";
        $params[] = $user['id'];
    }
    $sql .= " ORDER BY p.id";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    send(['ok' => true, 'products' => array_map('product_row', $stmt->fetchAll())]);
}

// ---------- everything below needs a wholesaler (or admin) ----------
$user = require_login(['wholesaler']);

// adding a product sends a form (because of the photo), the rest sends json
$isForm = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;
if ($method === 'POST' && $isForm) {
    // a custom header can't be sent by a normal html form from another site
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') fail('Bad request.');
    $in = $_POST;
} else {
    need_json();
    $in = body();
}

function category_id($slug) {
    $s = db()->prepare("SELECT id FROM categories WHERE slug = ?");
    $s->execute([$slug]);
    $id = $s->fetchColumn();
    if (!$id) fail('Unknown category.');
    return $id;
}

// finds the category with this name, or creates it
function find_or_add_category($label) {
    $s = db()->prepare("SELECT id FROM categories WHERE label = ?");
    $s->execute([$label]);
    $id = $s->fetchColumn();
    if ($id) return $id;

    // slug = short code used in the filter buttons, e.g. "Home & Kitchen" -> home-kitchen
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');
    $s = db()->prepare("SELECT 1 FROM categories WHERE slug = ?");
    $s->execute([$slug]);
    // empty (Nepali names), reserved or already used -> make a random one
    if ($slug === '' || $slug === 'all' || $s->fetch()) $slug = 'cat-' . bin2hex(random_bytes(4));
    $slug = substr($slug, 0, 50);

    db()->prepare("INSERT INTO categories (slug, label) VALUES (?, ?)")->execute([$slug, $label]);
    return db()->lastInsertId();
}

function check_product_fields($in) {
    $name = trim($in['name'] ?? '');
    $price = $in['price'] ?? null;
    $stock = $in['stock'] ?? null;
    if ($name === '') fail('Product name is required.');
    if (!is_numeric($price) || $price < 0) fail('Price must be a positive number.');
    if (!is_numeric($stock) || $stock < 0 || floor($stock) != $stock) fail('Stock must be a whole number, 0 or more.');
    if (preg_match('/^.{191}/us', $name)) fail('Product name is too long.');
}

// discount is a percent from 0 to 100 (missing / empty = 0)
function clean_discount($value) {
    if ($value === null || $value === '') return 0.0;
    if (!is_numeric($value) || $value < 0 || $value > 100) fail('Discount must be a percent between 0 and 100.');
    return round((float)$value, 2);
}

// saves the uploaded photo and returns its path (like uploads/products/ab12.jpg)
function save_image() {
    if (empty($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE) {
        fail('Please choose a product image.');
    }
    $file = $_FILES['image'];
    if ($file['error'] !== UPLOAD_ERR_OK) fail('The image could not be uploaded.');
    if ($file['size'] > 2 * 1024 * 1024) fail('The image must be smaller than 2 MB.');

    // look at the real file content, the file name can be faked
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$mime])) fail('Only JPG, PNG, WEBP or GIF images are allowed.');

    $folder = __DIR__ . '/../uploads/products';
    if (!is_dir($folder)) mkdir($folder, 0775, true);

    $name = bin2hex(random_bytes(8)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], "$folder/$name")) fail('Could not save the image.', 500);
    return 'uploads/products/' . $name;
}

// can this user touch this product?
function own_product($id, $user) {
    $s = db()->prepare("SELECT * FROM products WHERE id = ?");
    $s->execute([$id]);
    $p = $s->fetch();
    if (!$p) fail('Product not found.', 404);
    if ((int)$p['wholesaler_id'] !== $user['id']) {
        fail('That product belongs to another wholesaler.', 403);
    }
    return $p;
}

if ($method === 'POST') {
    check_product_fields($in);
    $discount = clean_discount($in['discount'] ?? null);
    // either an existing category (cat) or the name of a new one (new_category)
    $newCat = trim(preg_replace('/\s+/', ' ', $in['new_category'] ?? ''));
    $catId = null;
    if (($in['cat'] ?? '') === '__new') {
        if ($newCat === '') fail('Enter the new category name.');
        if (preg_match('/^.{51}/us', $newCat)) fail('Category name must be 50 characters or less.');
    } else {
        $catId = category_id($in['cat'] ?? '');
    }
    $image = save_image();

    try {
        // one transaction, so a failed product doesn't leave an empty category
        db()->beginTransaction();
        if ($catId === null) $catId = find_or_add_category($newCat);
        $stmt = db()->prepare("INSERT INTO products (wholesaler_id, category_id, name, price, discount, stock, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user['id'], $catId, trim($in['name']), $in['price'], $discount, (int)$in['stock'], $image]);
        $newId = (int)db()->lastInsertId();
        db()->commit();
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        @unlink(__DIR__ . '/../' . $image);   // don't leave the photo behind
        throw $e;
    }
    send(['ok' => true, 'id' => $newId], 201);
}

if ($method === 'PUT') {
    $id = (int)($in['id'] ?? 0);
    $product = own_product($id, $user);

    // price / discount update (used by the inline price editor on the wholesaler dashboard).
    // Send price, discount, or both. Existing orders and invoices keep the price they were placed at.
    if (!array_key_exists('name', $in) && !array_key_exists('stock', $in)
        && (array_key_exists('price', $in) || array_key_exists('discount', $in))) {
        $sets = [];
        $vals = [];
        if (array_key_exists('price', $in)) {
            if (!is_numeric($in['price']) || $in['price'] < 0) fail('Price must be a positive number.');
            $sets[] = 'price = ?';
            $vals[] = $in['price'];
        }
        if (array_key_exists('discount', $in)) {
            $sets[] = 'discount = ?';
            $vals[] = clean_discount($in['discount']);
        }
        $vals[] = $id;
        db()->prepare("UPDATE products SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
        $row = own_product($id, $user);
        $final = final_price($row['price'], $row['discount']);
        send(['ok' => true, 'price' => (float)$row['price'], 'discount' => (float)$row['discount'],
              'finalPrice' => $final, 'saved' => round((float)$row['price'] - $final, 2)]);
    }

    // stock-only update (used by the inline stock editor on the wholesaler dashboard)
    if (!array_key_exists('name', $in)) {
        $stock = $in['stock'] ?? null;
        if (!is_numeric($stock) || $stock < 0 || floor($stock) != $stock) fail('Stock must be a whole number, 0 or more.');
        db()->prepare("UPDATE products SET stock = ? WHERE id = ?")->execute([(int)$stock, $id]);
        send(['ok' => true]);
    }

    check_product_fields($in);
    $discount = array_key_exists('discount', $in) ? clean_discount($in['discount']) : (float)$product['discount'];
    $stmt = db()->prepare("UPDATE products SET category_id = ?, name = ?, price = ?, discount = ?, stock = ? WHERE id = ?");
    $stmt->execute([
        category_id($in['cat'] ?? ''),
        trim($in['name']),
        $in['price'],
        $discount,
        (int)$in['stock'],
        $id,
    ]);
    send(['ok' => true]);
}

// Databases created before this fix have a foreign key that refuses to delete a product once
// it is on ANY order, even an approved one that already has an invoice. This upgrades
// order_items one time so the product can be removed while the order lines (name, price, qty)
// and the invoices stay exactly as they were. It does nothing on a fresh install (init.sql
// already has the new rule) or after it has run once.
function allow_deleting_ordered_products() {
    $pdo = db();
    $fk = $pdo->query("SELECT rc.CONSTRAINT_NAME AS cname, rc.DELETE_RULE AS drule
                       FROM information_schema.REFERENTIAL_CONSTRAINTS rc
                       JOIN information_schema.KEY_COLUMN_USAGE k
                         ON k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
                        AND k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                        AND k.TABLE_NAME = rc.TABLE_NAME
                       WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
                         AND rc.TABLE_NAME = 'order_items'
                         AND k.COLUMN_NAME = 'product_id'")->fetch();
    if ($fk && $fk['drule'] === 'SET NULL') return;

    if ($fk) {
        if (!preg_match('/^\w+$/', $fk['cname'])) throw new Exception('Unexpected constraint name.');
        $pdo->exec("ALTER TABLE order_items DROP FOREIGN KEY `{$fk['cname']}`");
    }
    $pdo->exec("ALTER TABLE order_items MODIFY product_id INT UNSIGNED NULL");
    $pdo->exec("ALTER TABLE order_items ADD CONSTRAINT fk_order_items_product
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL");
}

if ($method === 'DELETE') {
    $id = (int)($in['id'] ?? 0);
    $product = own_product($id, $user);

    // A pending order still needs the product (the stock is taken when the order is approved),
    // so it has to be approved or rejected first. Approved/rejected orders and their invoices
    // do not need the product any more, they keep their own copy of the name and price.
    $pend = db()->prepare("SELECT COUNT(DISTINCT o.id)
                           FROM order_items oi JOIN orders o ON o.id = oi.order_id
                           WHERE oi.product_id = ? AND o.status = 'pending'");
    $pend->execute([$id]);
    $pending = (int)$pend->fetchColumn();
    if ($pending > 0) {
        $many = $pending > 1;
        fail("This product is in $pending pending order" . ($many ? 's' : '') . ". Approve or reject "
             . ($many ? 'them' : 'it') . " first, then delete the product.", 409);
    }

    allow_deleting_ordered_products();
    try {
        db()->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
    } catch (PDOException $e) {
        error_log($e->getMessage());
        fail('The product could not be deleted. Please try again.', 500);
    }
    if (!empty($product['image'])) @unlink(__DIR__ . '/../' . $product['image']);
    send(['ok' => true]);
}

fail('Method not allowed.', 405);
