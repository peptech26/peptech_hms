<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if (attempt_login($email, $pass)) {
        header('Location: index.php');
        exit;
    }
    $error = 'Invalid email or password.';
}
$settings = settings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — <?= e($settings['hotel_name'] ?? 'Hotel PMS') ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="auth">
    <div class="auth-card">
        <div class="auth-brand"><span class="brand-mark">◆</span> <?= e($settings['hotel_name'] ?? 'Aurora PMS') ?></div>
        <div class="auth-sub">Property Management System — staff sign in</div>

        <?php if ($error): ?>
            <div class="flash flash-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required autofocus placeholder="you@hotel.test">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="••••••••">
            </div>
            <button class="btn" type="submit">Sign in</button>
        </form>

        <div class="demo-note">
            <strong>Demo accounts</strong> (password: <code>password123</code>)<br>
            admin@hotel.test · frontdesk@hotel.test · house@hotel.test
        </div>
    </div>
</div>
</body>
</html>
