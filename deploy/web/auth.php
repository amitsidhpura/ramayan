<?php
// Login check shared by index.php, api.php and file.php.
// config.php (server only, never in git) defines PASSWORD_HASH and COOKIE_SECRET.
require __DIR__ . '/config.php';

const COOKIE = 'ramayana_auth';

function auth_token(): string {
    return hash_hmac('sha256', 'ramayana-reader|' . PASSWORD_HASH, COOKIE_SECRET);
}

function is_logged_in(): bool {
    return isset($_COOKIE[COOKIE]) && hash_equals(auth_token(), (string) $_COOKIE[COOKIE]);
}

function set_login_cookie(bool $on): void {
    setcookie(COOKIE, $on ? auth_token() : '', [
        'expires'  => $on ? time() + 365 * 86400 : time() - 3600,
        'path'     => dirname($_SERVER['SCRIPT_NAME']) . '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function require_login_or_403(): void {
    if (!is_logged_in()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Not logged in.');
    }
}
