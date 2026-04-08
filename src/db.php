<?php
declare(strict_types=1);

function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $path = getenv('GBU18_DB_PATH') ?: __DIR__ . '/../data/app.sqlite';
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);

    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    return $pdo;
}

function config_get(string $key, ?string $default = null): ?string {
    $st = db()->prepare('SELECT value FROM config WHERE key = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ? $row['value'] : $default;
}

function config_set(string $key, string $value): void {
    $st = db()->prepare(
        'INSERT INTO config(key, value) VALUES(?, ?)
         ON CONFLICT(key) DO UPDATE SET value = excluded.value'
    );
    $st->execute([$key, $value]);
}
