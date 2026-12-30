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

if (PHP_SAPI !== 'cli') {
    header_remove('X-Powered-By');   // ne pas annoncer la version de PHP
}

if (PHP_SAPI !== 'cli' && !defined('NO_SESSION')) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('EDTSESSID');
    // Cookie limité au dossier de l'application (ex. /planning/public/) : il ne se mélange pas
    // avec ceux d'une autre application du même domaine (WinFiol...).
    $cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
    // Session longue durée, propre à l'application : ses fichiers sont rangés dans storage/sessions,
    // à l'abri du nettoyage (et de la durée de vie courte) réglé par une autre application du serveur.
    $sessionLife = max(1, (int)config('app.session_days', 30)) * 86400;
    $sessionDir = dirname(__DIR__) . '/storage/sessions';
    if (!is_dir($sessionDir)) @mkdir($sessionDir, 0700, true);
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    ini_set('session.gc_maxlifetime', (string)$sessionLife);
    $cookieOptions = [
        'path'     => $cookiePath,
        'httponly' => true,
        'secure'   => $secure,
        'samesite' => 'Lax',
    ];
    session_set_cookie_params(['lifetime' => $sessionLife] + $cookieOptions);
    session_start();
    // Chaque visite repousse l'échéance : on n'est déconnecté qu'après $sessionLife sans venir
    // (une nouvelle session reçoit déjà son cookie de session_start)
    if (($_COOKIE[session_name()] ?? '') === session_id()) {
        setcookie(session_name(), session_id(), ['expires' => time() + $sessionLife] + $cookieOptions);
    }

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // Refuse caméra, micro et géolocalisation, et isole la fenêtre des autres sites
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    // Scripts uniquement depuis nos propres fichiers : une injection de HTML ne pourrait rien exécuter.
    // Les attributs style="..." restent permis (positions et couleurs des créneaux).
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data:; connect-src 'self'; worker-src 'self'; manifest-src 'self'; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    // HTTPS obligatoire pendant 1 an pour ce nom de domaine (envoyé seulement en HTTPS)
    if ($secure && config('app.hsts', true)) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
