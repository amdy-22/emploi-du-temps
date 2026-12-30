<?php
declare(strict_types=1);
/**
 * Routeur pour le serveur de développement PHP (adresses sans .php, API) :
 *   php -S localhost:8000 -t public public/router.php
 * Inutile sous Apache (le .htaccess s'en charge).
 */
$_SERVER['CLEAN_URLS'] = '1';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

if (str_contains($path, '..')) {
    http_response_code(400);
    exit;
}
if ($path === '/router.php') {
    http_response_code(404);
    exit;
}
if (preg_match('#^/api(/|$)#', $path)) {
    require __DIR__ . '/api.php';
    return true;
}
if ($path !== '/' && is_file(__DIR__ . $path)) {
    return false; // fichier statique ou .php existant : servi tel quel
}
$file = $path === '/' ? __DIR__ . '/index.php' : __DIR__ . rtrim($path, '/') . '.php';
if (is_file($file)) {
    $_SERVER['SCRIPT_NAME'] = '/' . basename($file);
    require $file;
    return true;
}
$_SERVER['SCRIPT_NAME'] = '/404.php';
require __DIR__ . '/404.php';
return true;
