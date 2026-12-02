<?php

require_once __DIR__ . '/env.php';

load_env(dirname(__DIR__) . '/.env');

define('APP_NAME', 'Concert Buddy');
define('APP_VERSION', '2.0.0');
define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $file = APP_ROOT . '/models/' . $class . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

$appUrl = env_required('APP_URL');

if (!str_ends_with($appUrl, '/')) {
    $appUrl .= '/';
}

$appPath = (string) (parse_url($appUrl, PHP_URL_PATH) ?: '/');

if (!str_starts_with($appPath, '/')) {
    $appPath = '/' . $appPath;
}

if (!str_ends_with($appPath, '/')) {
    $appPath .= '/';
}

define('BASE_URL', $appUrl);
define('BASE_PATH', $appPath);

date_default_timezone_set(env_required('APP_TIMEZONE'));

error_reporting(E_ALL);
ini_set('log_errors', '1');

if (env_required('APP_ENV') !== 'development') {
    ini_set('display_errors', '0');
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

require_once __DIR__ . '/database.php';
require_once APP_ROOT . '/includes/helpers.php';
require_once APP_ROOT . '/includes/csrf.php';
require_once APP_ROOT . '/includes/flash.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/services.php';
require_once APP_ROOT . '/includes/icons.php';
require_once APP_ROOT . '/includes/crud.php';
