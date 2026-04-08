<?php
declare(strict_types=1);
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/progress.php';

$summary = progress_summary();
$board   = leaderboard();
$wps     = waypoints();
$recent  = recent_activities(10);

$startDate = config_get('campaign_start_date') ?: date('Y-m-d');
$daysSince = (int)((time() - strtotime($startDate)) / 86400);

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>GB U18 Dragon Boat — Paddle to Munich</title>
<link rel="stylesheet" href="/assets/app.css">
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css">
</head>
<body>
<header class="hero">
  <h1>Paddle to Munich</h1>
  <p class="tagline">GB U18 Dragon Boat squad — fundraising for the European Championships</p>
  <div class="stats">
    <div class="stat"><span class="num"><?= number_format($summary['total_km'], 1) ?></span><span class="lbl">km paddled</span></div>
    <div class="stat"><span class="num"><?= number_format($summary['target_km'], 0) ?></span><span class="lbl">km target</span></div>
    <div class="stat"><span class="num"><?= number_format($summary['percent'], 1) ?>%</span><span class="lbl">complete</span></div>
    <div class="stat"><span class="num"><?= number_format($summary['remaining_km'], 1) ?></span><span class="lbl">km to go</span></div>
  </div>
  <div class="progress"><div class="bar" style="width: <?= $summary['percent'] ?>%"></div></div>
</header>

<section class="map-section">
  <div id="map"></div>
</section>

<section class="badges">
  <h2>Clubs reached</h2>
  <ul>
    <?php foreach ($wps as $w): $unlocked = !empty($w['unlocked_at']); ?>
      <li class="badge <?= $unlocked ? 'unlocked' : 'locked' ?>">
        <span class="name"><?= h($w['name']) ?></span>
        <span class="km"><?= number_format((float)$w['cum_km'], 0) ?> km</span>
        <?php if ($unlocked): ?><span class="date"><?= h($w['unlocked_at']) ?></span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="leaderboard">
  <h2>Leaderboard</h2>
  <table>
    <thead><tr><th>#</th><th>Paddler</th><th>km</th><th>Sessions</th><th>Last activity</th></tr></thead>
    <tbody>
    <?php foreach ($board as $i => $p): ?>
      <tr>
        <td><?= $i + 1 ?></td>
        <td><?= h($p['display_name']) ?></td>
        <td><?= number_format(((int)$p['distance_m']) / 1000, 1) ?></td>
        <td><?= (int)$p['sessions'] ?></td>
        <td><?= h($p['last_date'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$board): ?><tr><td colspan="5" class="empty">No paddlers yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>

<section class="recent">
  <h2>Recent activities</h2>
  <ul>
    <?php foreach ($recent as $a): ?>
      <li>
        <strong><?= h($a['display_name']) ?></strong>
        — <?= number_format(((int)$a['distance_m']) / 1000, 1) ?> km
        (<?= h($a['sport_type']) ?>) <span class="date"><?= h($a['activity_date']) ?></span>
      </li>
    <?php endforeach; ?>
    <?php if (!$recent): ?><li class="empty">No activities yet.</li><?php endif; ?>
  </ul>
</section>

<footer>
  <p>Day <?= $daysSince ?> of the challenge. <a href="#">Donate ›</a></p>
</footer>

<script>
window.GBU18 = {
  progressFraction: <?= json_encode($summary['fraction']) ?>,
  waypoints: <?= json_encode(array_map(fn($w) => [
      'name' => $w['name'], 'lat' => (float)$w['lat'], 'lon' => (float)$w['lon'],
      'cum_km' => (float)$w['cum_km'], 'unlocked' => !empty($w['unlocked_at'])
  ], $wps)) ?>
};
</script>
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script>
<script src="https://unpkg.com/@turf/turf@7/turf.min.js"></script>
<script src="/assets/app.js"></script>
</body>
</html>
