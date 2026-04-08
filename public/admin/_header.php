<?php
// Requires auth.php to have been included already.
$_flashes = flashes();
$_cur = basename($_SERVER['PHP_SELF'], '.php');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin — Paddle to Munich</title>
<link rel="stylesheet" href="/assets/admin.css">
</head>
<body>
<nav class="admin-nav">
  <span class="brand">Paddle to Munich</span>
  <a href="/admin/" class="<?= $_cur === 'index' ? 'active' : '' ?>">Dashboard</a>
  <a href="/admin/activities.php" class="<?= $_cur === 'activities' ? 'active' : '' ?>">Activities</a>
  <a href="/admin/paddlers.php" class="<?= $_cur === 'paddlers' ? 'active' : '' ?>">Paddlers</a>
  <a href="/admin/config.php" class="<?= $_cur === 'config' ? 'active' : '' ?>">Config</a>
  <form method="post" action="/admin/" class="logout-form" style="margin:0">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="logout">
    <button type="submit" class="logout-btn">Logout</button>
  </form>
</nav>
<?php if ($_flashes): ?>
<div class="flashes">
  <?php foreach ($_flashes as $f): ?>
  <div class="flash flash-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<main>
