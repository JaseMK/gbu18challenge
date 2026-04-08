<?php
declare(strict_types=1);
require __DIR__ . '/../../src/auth.php';
require_login();

$db = db();

// ---- POST handlers ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name  = trim($_POST['display_name'] ?? '');
        $first = trim($_POST['strava_first'] ?? '') ?: null;
        $last  = trim($_POST['strava_last'] ?? '') ?: null;
        if (!$name) {
            flash('err', 'Display name is required.');
        } else {
            try {
                $db->prepare(
                    "INSERT INTO paddler (display_name, strava_first, strava_last, active, created_at)
                     VALUES (?, ?, ?, 1, datetime('now'))"
                )->execute([$name, $first, $last]);
                flash('ok', "Paddler \"$name\" added.");
            } catch (PDOException) {
                flash('err', 'A paddler with that Strava name combination already exists.');
            }
        }
        header('Location: /admin/paddlers.php');
        exit;
    }

    if ($action === 'edit') {
        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim($_POST['display_name'] ?? '');
        $first = trim($_POST['strava_first'] ?? '') ?: null;
        $last  = trim($_POST['strava_last'] ?? '') ?: null;
        if (!$id || !$name) {
            flash('err', 'Display name is required.');
        } else {
            try {
                $db->prepare(
                    "UPDATE paddler SET display_name=?, strava_first=?, strava_last=? WHERE id=?"
                )->execute([$name, $first, $last, $id]);
                flash('ok', 'Paddler updated.');
            } catch (PDOException) {
                flash('err', 'A paddler with that Strava name combination already exists.');
            }
        }
        header('Location: /admin/paddlers.php');
        exit;
    }

    if ($action === 'toggle-active') {
        $id  = (int)($_POST['id'] ?? 0);
        $cur = (int)$db->query("SELECT active FROM paddler WHERE id = $id")->fetchColumn();
        $db->prepare("UPDATE paddler SET active = ? WHERE id = ?")->execute([1 - $cur, $id]);
        flash('ok', $cur ? 'Paddler deactivated.' : 'Paddler reactivated.');
        header('Location: /admin/paddlers.php');
        exit;
    }

    if ($action === 'merge') {
        $keep   = (int)($_POST['keep_id']   ?? 0);
        $remove = (int)($_POST['remove_id'] ?? 0);
        if (!$keep || !$remove || $keep === $remove) {
            flash('err', 'Select two different paddlers to merge.');
        } else {
            $db->prepare("UPDATE activity SET paddler_id = ? WHERE paddler_id = ?")
               ->execute([$keep, $remove]);
            $db->prepare("DELETE FROM paddler WHERE id = ?")->execute([$remove]);
            flash('ok', 'Paddlers merged.');
        }
        header('Location: /admin/paddlers.php');
        exit;
    }

    if ($action === 'delete') {
        $id   = (int)($_POST['id'] ?? 0);
        $acts = (int)$db->query("SELECT COUNT(*) FROM activity WHERE paddler_id = $id")->fetchColumn();
        if ($acts > 0) {
            flash('err', "Cannot delete: paddler has $acts activities. Deactivate instead, or merge first.");
        } else {
            $db->prepare("DELETE FROM paddler WHERE id = ?")->execute([$id]);
            flash('ok', 'Paddler deleted.');
        }
        header('Location: /admin/paddlers.php');
        exit;
    }
}

// ---- GET: load data ----
$edit_id  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$edit_row = null;
if ($edit_id) {
    $s = $db->prepare("SELECT * FROM paddler WHERE id = ?");
    $s->execute([$edit_id]);
    $edit_row = $s->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$edit_row) {
        flash('err', 'Paddler not found.');
        header('Location: /admin/paddlers.php');
        exit;
    }
}

$paddlers = $db->query(
    "SELECT p.*, COUNT(a.id) AS act_count
     FROM paddler p
     LEFT JOIN activity a ON a.paddler_id = p.id
     GROUP BY p.id
     ORDER BY p.active DESC, p.display_name"
)->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/_header.php';
?>
<h1>Paddlers</h1>

<!-- Add / Edit form -->
<div class="card">
<?php if ($edit_row): ?>
  <h2>Edit paddler</h2>
  <form method="post">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id"     value="<?= $edit_id ?>">
    <div class="form-row">
      <div class="form-group">
        <label>Display name * <small style="font-weight:normal">(e.g. "Alex P")</small></label>
        <input type="text" name="display_name" value="<?= h($edit_row['display_name']) ?>" required>
      </div>
      <div class="form-group">
        <label>Strava first name</label>
        <input type="text" name="strava_first" value="<?= h($edit_row['strava_first'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Strava last name</label>
        <input type="text" name="strava_last" value="<?= h($edit_row['strava_last'] ?? '') ?>">
      </div>
      <div class="form-group" style="flex-direction:row;gap:6px">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="/admin/paddlers.php" class="btn btn-ghost">Cancel</a>
      </div>
    </div>
  </form>
<?php else: ?>
  <h2>Add paddler</h2>
  <form method="post">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="add">
    <div class="form-row">
      <div class="form-group">
        <label>Display name * <small style="font-weight:normal">(e.g. "Alex P")</small></label>
        <input type="text" name="display_name" required placeholder="Alex P">
      </div>
      <div class="form-group">
        <label>Strava first name <small style="font-weight:normal">(optional — used for auto-mapping)</small></label>
        <input type="text" name="strava_first" placeholder="Alex">
      </div>
      <div class="form-group">
        <label>Strava last name</label>
        <input type="text" name="strava_last" placeholder="Potter">
      </div>
      <div class="form-group" style="justify-content:flex-end">
        <button type="submit" class="btn btn-primary">Add paddler</button>
      </div>
    </div>
  </form>
<?php endif; ?>
</div>

<?php if (count($paddlers) >= 2): ?>
<div class="card">
  <h2>Merge paddlers</h2>
  <p style="margin-top:0;font-size:12px;color:#666">
    Moves all activities from the removed paddler to the kept paddler, then deletes the removed entry.
  </p>
  <form method="post" onsubmit="return confirm('Merge these paddlers? This cannot be undone.')">
    <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="merge">
    <div class="form-row">
      <div class="form-group">
        <label>Remove (will be deleted)</label>
        <select name="remove_id" required>
          <?php foreach ($paddlers as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= h($p['display_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Keep (activities transferred here)</label>
        <select name="keep_id" required>
          <?php foreach ($paddlers as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= h($p['display_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="justify-content:flex-end">
        <button type="submit" class="btn btn-warning">Merge</button>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>All paddlers</h2>
  <?php if (!$paddlers): ?>
    <p style="color:#888;margin:0">No paddlers yet.</p>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Display name</th>
        <th>Strava first</th>
        <th>Strava last</th>
        <th>Activities</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($paddlers as $p): ?>
      <tr class="<?= $p['active'] ? '' : 'inactive' ?>">
        <td><?= h($p['display_name']) ?></td>
        <td><?= h($p['strava_first'] ?? '—') ?></td>
        <td><?= h($p['strava_last']  ?? '—') ?></td>
        <td><?= (int)$p['act_count'] ?></td>
        <td>
          <?= $p['active']
            ? '<span class="tag tag-approved">active</span>'
            : '<span class="tag tag-pending">inactive</span>' ?>
        </td>
        <td style="white-space:nowrap">
          <a href="/admin/paddlers.php?edit=<?= (int)$p['id'] ?>"
             class="btn btn-sm btn-ghost">Edit</a>
          <form method="post" style="display:inline">
            <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="toggle-active">
            <input type="hidden" name="id"     value="<?= (int)$p['id'] ?>">
            <button type="submit" class="btn btn-sm btn-ghost">
              <?= $p['active'] ? 'Deactivate' : 'Reactivate' ?>
            </button>
          </form>
          <?php if (!(int)$p['act_count']): ?>
          <form method="post" style="display:inline"
                onsubmit="return confirm('Delete this paddler?')">
            <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id"     value="<?= (int)$p['id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">Del</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
