<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function _sess(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function is_logged_in(): bool {
    _sess();
    return !empty($_SESSION['admin_ok']);
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: /admin/');
        exit;
    }
}

function admin_login(string $password): bool {
    _sess();
    $hash = config_get('admin_password_hash', '');
    if (!$hash || !password_verify($password, $hash)) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['admin_ok'] = true;
    return true;
}

function admin_setup(string $password): void {
    config_set('admin_password_hash', password_hash($password, PASSWORD_DEFAULT));
    _sess();
    session_regenerate_id(true);
    $_SESSION['admin_ok'] = true;
}

function admin_logout(): void {
    _sess();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: /admin/');
    exit;
}

function csrf_token(): string {
    _sess();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void {
    _sess();
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Bad CSRF token.');
    }
}

function flash(string $type, string $msg): void {
    _sess();
    $_SESSION['flashes'][] = compact('type', 'msg');
}

function flashes(): array {
    _sess();
    $f = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $f;
}
