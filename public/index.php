<?php
declare(strict_types=1);
// Avec "php -S" sans router.php, toute adresse inconnue arrive ici : on affiche la page 404
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
if ($path !== $base && $path !== $base . 'index.php') {
    require __DIR__ . '/404.php';
    exit;
}

require __DIR__ . '/../app/bootstrap.php';
redirect(current_user() ? 'week' : 'login');