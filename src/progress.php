<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function total_distance_m(): int {
    $row = db()->query('SELECT COALESCE(SUM(distance_m),0) s FROM activity WHERE approved = 1')->fetch();
    return (int)$row['s'];
}

function leaderboard(): array {
    $sql = "SELECT p.id, p.display_name,
                   COALESCE(SUM(a.distance_m),0) AS distance_m,
                   COUNT(a.id) AS sessions,
                   MAX(a.activity_date) AS last_date
            FROM paddler p
            LEFT JOIN activity a ON a.paddler_id = p.id AND a.approved = 1
            WHERE p.active = 1
            GROUP BY p.id
            ORDER BY distance_m DESC";
    return db()->query($sql)->fetchAll();
}

function waypoints(): array {
    return db()->query('SELECT * FROM waypoint ORDER BY ord')->fetchAll();
}

function recent_activities(int $limit = 10): array {
    $st = db()->prepare(
        "SELECT a.*, p.display_name
         FROM activity a JOIN paddler p ON p.id = a.paddler_id
         WHERE a.approved = 1
         ORDER BY a.activity_date DESC, a.id DESC
         LIMIT ?"
    );
    $st->bindValue(1, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function progress_summary(): array {
    $totalM = total_distance_m();
    $totalKm = $totalM / 1000.0;
    $targetKm = (float)(config_get('target_km') ?: '1600');
    $fraction = $targetKm > 0 ? min($totalKm / $targetKm, 1.0) : 0.0;
    return [
        'total_km'  => $totalKm,
        'target_km' => $targetKm,
        'remaining_km' => max($targetKm - $totalKm, 0),
        'fraction'  => $fraction,
        'percent'   => $fraction * 100,
    ];
}

/** Recompute waypoint unlock dates by replaying approved activities chronologically. */
function recompute_unlocks(): void {
    $pdo = db();
    $pdo->exec('UPDATE waypoint SET unlocked_at = NULL');
    $wps = $pdo->query('SELECT id, cum_km FROM waypoint ORDER BY ord')->fetchAll();
    $acts = $pdo->query(
        'SELECT distance_m, activity_date FROM activity
         WHERE approved = 1 ORDER BY activity_date ASC, id ASC'
    )->fetchAll();
    $cumKm = 0.0;
    $idx = 0;
    $upd = $pdo->prepare('UPDATE waypoint SET unlocked_at = ? WHERE id = ?');
    foreach ($acts as $a) {
        $cumKm += $a['distance_m'] / 1000.0;
        while ($idx < count($wps) && $cumKm >= (float)$wps[$idx]['cum_km']) {
            $upd->execute([$a['activity_date'], $wps[$idx]['id']]);
            $idx++;
        }
        if ($idx >= count($wps)) break;
    }
}
