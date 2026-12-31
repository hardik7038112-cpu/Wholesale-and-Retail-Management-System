<?php
require __DIR__ . '/db.php';

// usage: api/auth.php?action=login | register | logout | me
$action = $_GET['action'] ?? '';

if ($action === 'me') {
    send(['ok' => true, 'user' => current_user()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Use POST.', 405);
need_json();
$in = body();

if ($action === 'login') {
    $email = strtolower(trim($in['email'] ?? ''));
    $password = $in['password'] ?? '';
    $role = $in['role'] ?? '';

    $stmt = db()->prepare("SELECT * FROM users WHERE email = ? AND role = ?");
    $stmt->execute([$email, $role]);
    $u = $stmt->fetch();

    if (!$u || !password_verify($password, $u['password_hash'])) {
        fail('Invalid email, password, or role.', 401);
    }
    if ($u['role'] === 'wholesaler' && strcasecmp($u['email'], WHOLESALER_EMAIL) !== 0) {
        fail('Invalid email, password, or role.', 401);
    }
    // retailers can only log in after the wholesaler has approved them
    if ($u['role'] === 'retailer' && $u['status'] === 'rejected') {
        fail('Your account was rejected by the wholesaler.', 403);
    }
    if ($u['role'] === 'retailer' && $u['status'] !== 'approved') {
        fail('Your account is still waiting for approval by the wholesaler. You can log in once it is approved.', 403);
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$u['id'],
        'name' => $u['name'],
        'email' => $u['email'],
        'role' => $u['role'],
    ];
    $_SESSION['pw'] = password_mark($u['password_hash']);
    send(['ok' => true, 'user' => $_SESSION['user']]);
}

if ($action === 'register') {
    $name = trim($in['name'] ?? '');
    $email = strtolower(trim($in['email'] ?? ''));
    $password = $in['password'] ?? '';
    $role = $in['role'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('Please enter a valid name and email.');
    }
    if (!preg_match('/^[0-9]{10}$/', trim($in['phone'] ?? ''))) fail('Phone number must be exactly 10 digits.');
    if (strlen($password) < 6) fail('Password must be at least 6 characters.');
    // only retailers can register, there is a single wholesaler account
    if ($role !== 'retailer') fail('Only retailer registration is available.', 403);

    $check = db()->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) fail('An account with this email already exists.', 409);

    $stmt = db()->prepare("INSERT INTO users (name, email, password_hash, role, phone, location, business_cat, status)
                           VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
    $stmt->execute([
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $role,
        trim($in['phone'] ?? '') ?: null,
        trim($in['location'] ?? '') ?: null,
        null,
    ]);
    send(['ok' => true, 'message' => 'Account created. You can log in after the wholesaler approves it.'], 201);
}

if ($action === 'change_password') {
    $user = require_login();
    $current = (string)($in['current'] ?? '');
    $new = (string)($in['new'] ?? '');

    $stmt = db()->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    if (!password_verify($current, $stmt->fetchColumn())) fail('Your current password is wrong.');
    if (strlen($new) < 6) fail('New password must be at least 6 characters.');
    if ($new === $current) fail('New password must be different from the current one.');

    $hash = password_hash($new, PASSWORD_DEFAULT);
    db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $user['id']]);

    session_regenerate_id(true);
    $_SESSION['pw'] = password_mark($hash);   // stay logged in here
    send(['ok' => true, 'message' => 'Password changed.']);
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    send(['ok' => true]);
}

fail('Unknown action.', 404);
