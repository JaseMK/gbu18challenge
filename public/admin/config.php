<?php
declare(strict_types=1);
require __DIR__ . '/../../src/auth.php';
require_login();

const SPORT_TYPES = [
    'StandUpPaddling', 'Canoeing', 'Rowing', 'Kayaking',
    'VirtualRow', 'Swim', 'Run', 'Walk',
];

$db = db();

// ---- POST handlers ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'save-config') {
        $target  = max(1, (int)($_POST['target_km'] ?? 1600));
        $start   = trim($_POST['campaign_start_date'] ?? '');
        $auto_ap = isset($_POST['auto_approve']) ? 1 : 0;
        $sports  = array_values(array_filter(
            array_map('trim', (array)($_POST['sport_types'] ?? []))
        ));

        if (!$start || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            flash('err', 'Invalid start date.');
        } elseif (empty($sports)) {
            flash('err', 'At least one sport type must be selected.');
        } else {
            config_set('target_km', (string)$target);
            config_set('campaign_start_date', $start);
            config_set('auto_approve', (string)$auto_ap);
            config_set('allowed_sport_types', json_encode($sports));
            flash('ok', 'Config saved.');
        }
        header('Location: /admin/config.php');
        exit;
    }

    if ($action === 'change-password') {
        $cur = $_POST['current_password'] ?? '';
        $pw  = $_POST['new_password']     ?? '';
        $pw2 = $_POST['new_password2']    ?? '';

        $existing = config_get('admin_password_hash', '');
        if ($existing && !password_verify($cur, $existing)) {
            flash('err', 'Current password is incorrect.');
        } elseif (strlen($pw) < 8) {
            flash('err', 'New password must be at least 8 characters.');
        } elseif ($pw !== $pw2) {
            flash('err', 'Passwords do not match.');
        } else {
            config_set('admin_password_hash', password_hash($pw, PASSWORD_DEFAULT));
            flash('ok', 'Password changed successfully.');
        }
        header('Location: /admin/config.php');
        exit;
    }
}

// ---- Read current config ----
$target      = config_get('target_km', '1600');
$start_date  = config_get('campaign_start_date', date('Y-m-d'));
$auto_app    = (int)config_get('auto_approve', '1');
$cur_sports  = json_decode(
    config_get('allowed_sport_types', '["StandUpPaddling","Canoeing"]'), true
) ?: [];

require __DIR__ . '/_header.php';
?>
<h1>Campaign Config</h1>

<div class="card">
  <h2>Campaign settings</h2>
  <form method="post">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="save-config">
    <div style="display:flex;flex-direction:column;gap:16px;max-width:480px">

      <div class="form-group">
        <label>Target distance (km)</label>
        <input type="number" name="target_km" value="<?= (int)$target ?>"
               min="1" required style="width:120px">
      </div>

      <div class="form-group">
        <label>Campaign start date</label>
        <input type="date" name="campaign_start_date"
               value="<?= h($start_date) ?>" required>
      </div>

      <div class="form-group">
        <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer">
          <input type="checkbox" name="auto_approve" value="1"
                 <?= $auto_app ? 'checked' : '' ?>>
          <span>
            <strong>Auto-approve</strong> new Strava activities
            <span style="display:block;font-size:12px;color:#666;font-weight:normal">
              Uncheck to require manual review before activities count toward the total.
            </span>
          </span>
        </label>
      </div>

      <div class="form-group">
        <label>Allowed sport types</label>
        <ul class="check-list" style="margin-top:6px">
          <?php foreach (SPORT_TYPES as $st): ?>
          <li>
            <label>
              <input type="checkbox" name="sport_types[]" value="<?= h($st) ?>"
                     <?= in_array($st, $cur_sports, true) ? 'checked' : '' ?>>
              <?= h($st) ?>
            </label>
          </li>
          <?php endforeach; ?>
          <?php foreach (array_diff($cur_sports, SPORT_TYPES) as $custom): ?>
          <li>
            <label>
              <input type="checkbox" name="sport_types[]" value="<?= h($custom) ?>" checked>
              <?= h($custom) ?> <em style="font-size:11px;color:#888">(custom)</em>
            </label>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div>
        <button type="submit" class="btn btn-primary">Save config</button>
      </div>
    </div>
  </form>
</div>

<div class="card">
  <h2>Change admin password</h2>
  <form method="post" style="max-width:320px">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="change-password">
    <div style="display:flex;flex-direction:column;gap:12px">
      <div class="form-group">
        <label>Current password</label>
        <input type="password" name="current_password">
        <small style="color:#888">Leave blank if none is set.</small>
      </div>
      <div class="form-group">
        <label>New password <small style="font-weight:normal">(min 8 chars)</small></label>
        <input type="password" name="new_password" required minlength="8">
      </div>
      <div class="form-group">
        <label>Confirm new password</label>
        <input type="password" name="new_password2" required>
      </div>
      <div>
        <button type="submit" class="btn btn-primary">Change password</button>
      </div>
    </div>
  </form>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
