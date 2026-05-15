<?php
// Update BASE_URL if your folder name inside htdocs is different.
define('APP_NAME', 'Muncho');
define('BASE_URL', '/muncho');

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'muncho_db');
define('DB_USER', 'root');
define('DB_PASS', '');

date_default_timezone_set('Asia/Karachi');

define('SESSION_TIMEOUT_SECONDS', 1800);
define('SESSION_REGENERATE_SECONDS', 600);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $sessionPath = __DIR__ . '/../storage/sessions';
    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0775, true);
    }
    if (is_writable($sessionPath)) {
        session_save_path($sessionPath);
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}
