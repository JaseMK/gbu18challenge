<?php
declare(strict_types=1);
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/progress.php';
require_login();

$db = db();

function paddler_options(PDO $db, int $selected = 0): string {
    $rows = $db->query(
        "SELECT id, display_name FROM paddler WHERE active = 1 ORDER BY display_name"
    )->fetchAll(PDO::FETCH_ASSOC);
    $out = '<option value="">— select —</option>';
    foreach ($rows as $r) {
        $sel  = ((int)$r['id'] === $selected) ? ' selected' : '';
        $name = htmlspecialchars($r['display_name'], ENT_QUOTES, 'UTF-8');
        $out .= '<option value="' . (int)$r['id'] . '"' . $sel . '>' . $name . '</option>';
    }
    return $out;
}

$auto_approve = (int)config_get('auto_approve', '1');
$allowed_raw  = config_get('allowed_sport_types', '["StandUpPaddling","Canoeing"]');
$allowed      = json_decode($allowed_raw, true) ?: ['StandUpPaddling', 'Canoeing'];

// ---- POST handlers ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $pid   = (int)($_POST['paddler_id'] ?? 0);
        $sport = trim($_POST['sport_type'] ?? '');
        $dist  = (float)str_replace(',', '.', $_POST['distance_km'] ?? '0');
        $date  = trim($_POST['activity_date'] ?? '');
        $note  = trim($_POST['note'] ?? '') ?: null;

        if (!$pid || !$sport || $dist <= 0 || !$date) {
            flash('err', 'Paddler, sport type, distance, and date are all required.');
        } else {
            $db->prepare(
                "INSERT INTO activity
                    (paddler_id, source, sport_type, distance_m, activity_date, approved, note, created_at)
                 VALUES (?, 'manual', ?, ?, ?, ?, ?, datetime('now'))"
            )->execute([$pid, $sport, (int)round($dist * 1000), $date, $auto_approve, $note]);
            recompute_unlocks();
            flash('ok', 'Activity added.');
        }
        header('Location: /admin/activities.php');
        exit;
    }

    if ($action === 'edit') {
        $id    = (int)($_POST['id'] ?? 0);
        $pid   = (int)($_POST['paddler_id'] ?? 0);
        $sport = trim($_POST['sport_type'] ?? '');
        $dist  = (float)str_replace(',', '.', $_POST['distance_km'] ?? '0');
        $date  = trim($_POST['activity_date'] ?? '');
        $note  = trim($_POST['note'] ?? '') ?: null;
        $appr  = (int)(bool)($_POST['approved'] ?? 0);

        if (!$id || !$pid || !$sport || $dist <= 0 || !$date) {
            flash('err', 'All required fields must be filled in.');
            header('Location: /admin/activities.php?edit=' . $id);
        } else {
            $db->prepare(
                "UPDATE activity
                 SET paddler_id=?, sport_type=?, distance_m=?, activity_date=?, approved=?, note=?
                 WHERE id=?"
            )->execute([$pid, $sport, (int)round($dist * 1000), $date, $appr, $note, $id]);
            recompute_unlocks();
            flash('ok', 'Activity updated.');
            header('Location: /admin/activities.php');
        }
        exit;
    }

    if ($action === 'toggle-approve') {
        $id  = (int)($_POST['id'] ?? 0);
        $cur = (int)$db->query("SELECT approved FROM activity WHERE id = $id")->fetchColumn();
        $db->prepare("UPDATE activity SET approved = ? WHERE id = ?")->execute([1 - $cur, $id]);
        recompute_unlocks();
        flash('ok', $cur ? 'Activity unapproved.' : 'Activity approved.');
        header('Location: /admin/activities.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $db->prepare("DELETE FROM activity WHERE id = ?")->execute([$id]);
        recompute_unlocks();
        flash('ok', 'Activity deleted.');
        header('Location: /admin/activities.php');
        exit;
    }
}

// ---- GET: load data ----
$edit_id  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$edit_row = null;
if ($edit_id) {
    $s = $db->prepare("SELECT * FROM activity WHERE id = ?");
    $s->execute([$edit_id]);
    $edit_row = $s->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$edit_row) {
        flash('err', 'Activity not found.');
        header('Location: /admin/activities.php');
        exit;
    }
}

$activities = $db->query(
    "SELECT a.*, p.display_name
     FROM activity a
     JOIN paddler p ON p.id = a.paddler_id
     ORDER BY a.activity_date DESC, a.id DESC
     LIMIT 200"
)->fetchAll(PDO::FETCH_ASSOC);

$paddlers_exist = (bool)$db->query(
    "SELECT 1 FROM paddler WHERE active = 1 LIMIT 1"
)->fetchColumn();

require __DIR__ . '/_header.php';
?>
<h1>Activities</h1>

<?php if (!$paddlers_exist): ?>
<div class="card">
  <p style="margin:0">No active paddlers yet. <a href="/admin/paddlers.php">Add paddlers first.</a></p>
</div>
<?php else: ?>

<div class="card">
  <?php if ($edit_row): ?>
  <h2>Edit activity #<?= $edit_id ?></h2>
  <form method="post">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id"     value="<?= $edit_id ?>">
    <div class="form-row">
      <div class="form-group">
        <label>Paddler *</label>
        <select name="paddler_id" required>
          <?= paddler_options($db, (int)$edit_row['paddler_id']) ?>
        </select>
      </div>
      <div class="form-group">
        <label>Sport type *</label>
        <input type="text" name="sport_type" value="<?= h($edit_row['sport_type']) ?>"
               list="sport-types" required>
      </div>
      <div class="form-group">
        <label>Distance (km) *</label>
        <input type="number" name="distance_km" style="width:100px"
               value="<?= number_format((int)$edit_row['distance_m'] / 1000, 3) ?>"
               step="0.001" min="0.001" required>
      </div>
      <div class="form-group">
        <label>Date *</label>
        <input type="date" name="activity_date" value="<?= h($edit_row['activity_date']) ?>" required>
      </div>
      <div class="form-group">
        <label>Approved</label>
        <select name="approved">
          <option value="1"<?= $edit_row['approved'] ? ' selected' : '' ?>>Yes</option>
          <option value="0"<?= !$edit_row['approved'] ? ' selected' : '' ?>>No (pending)</option>
        </select>
      </div>
      <div class="form-group">
        <label>Note</label>
        <input type="text" name="note" value="<?= h($edit_row['note'] ?? '') ?>" style="width:200px">
      </div>
      <div class="form-group" style="flex-direction:row;gap:6px">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="/admin/activities.php" class="btn btn-ghost">Cancel</a>
      </div>
    </div>
  </form>
  <?php else: ?>
  <h2>Add manual activity</h2>
  <form method="post">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="add">
    <div class="form-row">
      <div class="form-group">
        <label>Paddler *</label>
        <select name="paddler_id" required>
          <?= paddler_options($db) ?>
        </select>
      </div>
      <div class="form-group">
        <label>Sport type *</label>
        <input type="text" name="sport_type" list="sport-types" required placeholder="StandUpPaddling">
      </div>
      <div class="form-group">
        <label>Distance (km) *</label>
        <input type="number" name="distance_km" style="width:100px"
               step="0.001" min="0.001" required placeholder="0.000">
      </div>
      <div class="form-group">
        <label>Date *</label>
        <input type="date" name="activity_date" value="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="form-group">
        <label>Note</label>
        <input type="text" name="note" style="width:180px" placeholder="optional">
      </div>
      <div class="form-group" style="justify-content:flex-end">
        <button type="submit" class="btn btn-primary">Add activity</button>
      </div>
    </div>
  </form>
  <?php endif; ?>
</div>

<datalist id="sport-types">
  <?php foreach ($allowed as $st): ?>
  <option value="<?= h($st) ?>">
  <?php endforeach; ?>
</datalist>

<?php endif; ?>

<div class="card">
  <h2>All activities <small style="font-weight:normal;color:#888">(up to 200 most recent)</small></h2>
  <?php if (!$activities): ?>
    <p style="color:#888;margin:0">No activities yet.</p>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>Paddler</th>
        <th>Sport</th>
        <th>km</th>
        <th>Source</th>
        <th>Status</th>
        <th>Note</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($activities as $a): ?>
      <tr>
        <td><?= h($a['activity_date']) ?></td>
        <td><?= h($a['display_name']) ?></td>
        <td><?= h($a['sport_type']) ?></td>
        <td><?= number_format((int)$a['distance_m'] / 1000, 2) ?></td>
        <td><span class="tag tag-<?= h($a['source']) ?>"><?= h($a['source']) ?></span></td>
        <td>
          <form method="post" style="display:inline">
            <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="toggle-approve">
            <input type="hidden" name="id"     value="<?= (int)$a['id'] ?>">
            <button type="submit" class="btn btn-sm <?= $a['approved'] ? 'btn-success' : 'btn-warning' ?>">
              <?= $a['approved'] ? '✓ approved' : '⏳ pending' ?>
            </button>
          </form>
        </td>
        <td style="max-width:140px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"
            title="<?= h($a['note'] ?? '') ?>"><?= h($a['note'] ?? '') ?></td>
        <td style="white-space:nowrap">
          <a href="/admin/activities.php?edit=<?= (int)$a['id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="post" style="display:inline"
                onsubmit="return confirm('Delete this activity?')">
            <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id"     value="<?= (int)$a['id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
