<?php
declare(strict_types=1);

$configFile = __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    $configFile = __DIR__ . '/../config/config.example.php';
}
$GLOBALS['config'] = require $configFile;

date_default_timezone_set($GLOBALS['config']['app']['timezone'] ?? 'UTC');

if (!empty($GLOBALS['config']['app']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/events.php';
require __DIR__ . '/tasks.php';
require __DIR__ . '/webpush.php';
require __DIR__ . '/layout.php';

// Aligne le fuseau de MySQL sur celui de PHP (NOW(), expirations des jetons...)
db()->exec("SET time_zone = '" . (new DateTimeImmutable())->format('P') . "'");

if (PHP_SAPI !== 'cli' && !defined('NO_SESSION')) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('EDTSESSID');
    // Cookie limité au dossier de l'application (ex. /planning/public/) : il ne se mélange pas
    // avec ceux d'une autre application du même domaine (WinFiol...).
    $cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookiePath,
        'httponly' => true,
        'secure'   => $secure,
        'samesite' => 'Lax',
    ]);
    session_start();

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // Refuse caméra, micro et géolocalisation, et isole la fenêtre des autres sites
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
}
