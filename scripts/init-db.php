<?php
declare(strict_types=1);
require __DIR__ . '/../src/db.php';

$schema = <<<SQL
CREATE TABLE IF NOT EXISTS config (
  key   TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS paddler (
  id            INTEGER PRIMARY KEY,
  display_name  TEXT NOT NULL,
  strava_first  TEXT,
  strava_last   TEXT,
  active        INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_paddler_strava_name
  ON paddler(strava_first, strava_last);

CREATE TABLE IF NOT EXISTS activity (
  id              INTEGER PRIMARY KEY,
  paddler_id      INTEGER NOT NULL REFERENCES paddler(id) ON DELETE CASCADE,
  source          TEXT NOT NULL,
  sport_type      TEXT NOT NULL,
  distance_m      INTEGER NOT NULL,
  moving_time_s   INTEGER,
  activity_date   TEXT NOT NULL,
  dedupe_hash     TEXT,
  approved        INTEGER NOT NULL DEFAULT 1,
  note            TEXT,
  created_at      TEXT NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_activity_dedupe
  ON activity(dedupe_hash) WHERE dedupe_hash IS NOT NULL;

CREATE TABLE IF NOT EXISTS waypoint (
  id            INTEGER PRIMARY KEY,
  ord           INTEGER NOT NULL,
  name          TEXT NOT NULL,
  lat           REAL NOT NULL,
  lon           REAL NOT NULL,
  cum_km        REAL NOT NULL,
  unlocked_at   TEXT
);

CREATE TABLE IF NOT EXISTS poll_log (
  id           INTEGER PRIMARY KEY,
  ran_at       TEXT NOT NULL,
  ok           INTEGER NOT NULL,
  inserted     INTEGER NOT NULL,
  skipped      INTEGER NOT NULL,
  error        TEXT
);
SQL;

db()->exec($schema);

// Seed defaults
$defaults = [
    'target_km'             => '1600',
    'campaign_start_date'   => date('Y-m-d'),
    'auto_approve'          => '1',
    'allowed_sport_types'   => json_encode(['StandUpPaddling', 'Canoeing']),
    'strava_club_id'        => '1927857',
    'strava_client_id'      => '',
    'strava_client_secret'  => '',
    'strava_refresh_token'  => '',
    'strava_access_token'   => '',
    'strava_token_expires_at' => '0',
    'admin_password_hash'   => '',
];
foreach ($defaults as $k => $v) {
    if (config_get($k) === null) config_set($k, $v);
}

// Seed placeholder waypoints (UK clubs -> Munich) for dev
$wpCount = (int)db()->query('SELECT COUNT(*) c FROM waypoint')->fetch()['c'];
if ($wpCount === 0) {
    $waypoints = [
        ['Nottingham', 52.9548, -1.1581, 0],
        ['Worcester',  52.1920, -2.2200, 130],
        ['Reading',    51.4543, -0.9781, 290],
        ['London',     51.5074, -0.1278, 360],
        ['Dover',      51.1279,  1.3134, 480],
        ['Brussels',   50.8503,  4.3517, 700],
        ['Köln',       50.9375,  6.9603, 880],
        ['Frankfurt',  50.1109,  8.6821, 1060],
        ['Stuttgart',  48.7758,  9.1829, 1280],
        ['München',    48.1351, 11.5820, 1600],
    ];
    $st = db()->prepare(
        'INSERT INTO waypoint(ord,name,lat,lon,cum_km) VALUES(?,?,?,?,?)'
    );
    foreach ($waypoints as $i => $w) {
        $st->execute([$i, $w[0], $w[1], $w[2], $w[3]]);
    }
}

echo "DB initialised at " . (getenv('GBU18_DB_PATH') ?: __DIR__ . '/../data/app.sqlite') . "\n";
