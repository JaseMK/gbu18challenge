<?php
declare(strict_types=1);
require __DIR__ . '/../../src/auth.php';

// --- Actions (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'logout') {
        csrf_check();
        admin_logout(); // exits
    }

    if ($action === 'setup') {
        csrf_check();
        $pw  = $_POST['password'] ?? '';
        $pw2 = $_POST['password2'] ?? '';
        if (strlen($pw) < 8) {
            flash('err', 'Password must be at least 8 characters.');
        } elseif ($pw !== $pw2) {
            flash('err', 'Passwords do not match.');
        } else {
            admin_setup($pw);
            flash('ok', 'Password set. You are now logged in.');
            header('Location: /admin/');
            exit;
        }
    }

    if ($action === 'login') {
        csrf_check();
        if (admin_login($_POST['password'] ?? '')) {
            header('Location: /admin/');
            exit;
        }
        flash('err', 'Incorrect password.');
    }
}

$hash      = config_get('admin_password_hash', '');
$first_run = ($hash === '');

// Show login/setup page if not authenticated
if (!is_logged_in() || $first_run) {
    $page_flashes = flashes();
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin — Paddle to Munich</title>
<link rel="stylesheet" href="/assets/admin.css">
</head>
<body>
<div class="login-wrap card">
  <h1 style="margin-bottom:4px">Paddle to Munich</h1>
  <p style="margin-top:0;color:#666;font-size:13px">Admin area</p>
  <?php foreach ($page_flashes as $f): ?>
  <div class="flash flash-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
  <?php endforeach; ?>

  <?php if ($first_run): ?>
  <p style="margin-top:16px">First run — set an admin password to get started.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="setup">
    <div class="form-group" style="margin-bottom:10px">
      <label>New password (min 8 chars)</label>
      <input type="password" name="password" required minlength="8" autofocus>
    </div>
    <div class="form-group" style="margin-bottom:16px">
      <label>Confirm password</label>
      <input type="password" name="password2" required>
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%">Set password &amp; log in</button>
  </form>
  <?php else: ?>
  <form method="post" style="margin-top:16px">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="login">
    <div class="form-group" style="margin-bottom:16px">
      <label>Password</label>
      <input type="password" name="password" required autofocus>
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%">Log in</button>
  </form>
  <?php endif; ?>
</div>
</body>
</html>
<?php
    exit;
}

// --- Dashboard ---
require __DIR__ . '/../../src/progress.php';

$db         = db();
$summary    = progress_summary();
$total_act  = (int)$db->query("SELECT COUNT(*) FROM activity")->fetchColumn();
$pend_count = (int)$db->query("SELECT COUNT(*) FROM activity WHERE approved = 0")->fetchColumn();
$pad_count  = (int)$db->query("SELECT COUNT(*) FROM paddler WHERE active = 1")->fetchColumn();
$last_poll  = $db->query("SELECT ran_at, ok, inserted, error FROM poll_log ORDER BY id DESC LIMIT 1")
               ->fetch(PDO::FETCH_ASSOC);

require __DIR__ . '/_header.php';
?>
<h1>Dashboard</h1>

<div class="stat-grid">
  <div class="stat-box">
    <span class="num"><?= number_format($summary['total_km'], 1) ?></span>
    <span class="lbl">km paddled</span>
  </div>
  <div class="stat-box">
    <span class="num"><?= number_format($summary['percent'], 1) ?>%</span>
    <span class="lbl">of <?= number_format($summary['target_km'], 0) ?> km target</span>
  </div>
  <div class="stat-box">
    <span class="num"><?= $total_act ?><?= $pend_count ? " <small style='font-size:14px;color:#e9a820'>+$pend_count pending</small>" : '' ?></span>
    <span class="lbl">activities</span>
  </div>
  <div class="stat-box">
    <span class="num"><?= $pad_count ?></span>
    <span class="lbl">active paddlers</span>
  </div>
</div>

<div class="card">
  <h2>Strava poll</h2>
  <?php if ($last_poll): ?>
    <p style="margin:0">
      Last run: <strong><?= h($last_poll['ran_at']) ?></strong> —
      <?php if ($last_poll['ok']): ?>
        ✓ OK, <?= (int)$last_poll['inserted'] ?> new activities
      <?php else: ?>
        ✗ Error: <?= h($last_poll['error'] ?? 'unknown') ?>
      <?php endif; ?>
    </p>
  <?php else: ?>
    <p style="margin:0;color:#888">No polls yet. Strava integration comes in Phase 3.</p>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Quick actions</h2>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn btn-primary" href="/admin/activities.php">Manage activities</a>
    <a class="btn btn-ghost" href="/admin/paddlers.php">Manage paddlers</a>
    <a class="btn btn-ghost" href="/admin/config.php">Campaign config</a>
    <a class="btn btn-ghost" href="/" target="_blank">View public site ↗</a>
  </div>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
