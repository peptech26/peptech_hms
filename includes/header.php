<?php
require_once __DIR__ . '/auth.php';
require_login();

$user     = current_user();
$settings = settings();
$current  = basename($_SERVER['PHP_SELF']);

/** Nav items: [file, label, icon, roles(empty = all)] */
$nav = [
    ['index.php',          'Dashboard',        '▦', []],
    ['reservations.php',   'Reservations',     '▤', []],
    ['calendar.php',       'Calendar',         '▥', []],
    ['rooms.php',          'Rooms',            '⌂', []],
    ['housekeeping.php',   'Housekeeping',     '✦', []],
    ['guests.php',         'Guests (CRM)',     '☺', []],
    ['pos.php',            'Point of Sale',    '$', []],
    ['billing.php',        'Billing',          '▣', []],
    ['channels.php',       'Channel Manager',  '⇄', ['admin','manager']],
    ['messaging.php',      'Messaging',        '✉', ['admin','manager','front_desk']],
    ['reports.php',        'Reports',          '◔', ['admin','manager']],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($settings['hotel_name'] ?? 'Hotel PMS') ?> — <?= e($PAGE_TITLE ?? 'Dashboard') ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="layout">
    <!-- ===== Sidebar ===== -->
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <span class="brand-mark">◆</span>
            <span class="brand-text"><?= e($settings['hotel_name'] ?? 'Aurora PMS') ?></span>
        </div>
        <nav class="nav">
            <?php foreach ($nav as [$file, $label, $icon, $roles]): ?>
                <?php if (!empty($roles) && !in_array($user['role'], $roles, true)) continue; ?>
                <a href="<?= e($file) ?>" class="nav-item <?= $current === $file ? 'active' : '' ?>">
                    <span class="nav-icon"><?= $icon ?></span>
                    <span class="nav-label"><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot">
            <div class="uinfo">
                <div class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></div>
                <div>
                    <div class="uname"><?= e($user['name']) ?></div>
                    <div class="urole"><?= e(humanise($user['role'])) ?></div>
                </div>
            </div>
            <a href="logout.php" class="btn btn-ghost btn-sm">Sign out</a>
        </div>
    </aside>

    <!-- ===== Main ===== -->
    <div class="main">
        <header class="topbar">
            <button class="hamburger" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
            <h1 class="page-title"><?= e($PAGE_TITLE ?? 'Dashboard') ?></h1>
            <div class="topbar-right">
                <span class="pill"><?= date('D, d M Y') ?></span>
            </div>
        </header>

        <div class="content">
            <?php foreach (get_flashes() as $f): ?>
                <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
            <?php endforeach; ?>
