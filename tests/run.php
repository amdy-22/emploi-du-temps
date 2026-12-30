<?php
/**
 * Lanceur de tests minimal, sans dépendance (pas besoin de PHPUnit ni de base de données).
 * Utilisation : php tests/run.php
 * Chaque fichier tests/*_test.php appelle test('nom', function () { ... }).
 */
declare(strict_types=1);

$GLOBALS['config'] = [
    'app' => ['name' => 'Mon Emploi du Temps', 'url' => 'https://exemple.test', 'timezone' => 'Africa/Porto-Novo'],
    'db'  => [],
];
date_default_timezone_set('Africa/Porto-Novo');

require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/events.php';
require __DIR__ . '/../app/importer.php';
require __DIR__ . '/../app/ical.php';
require __DIR__ . '/../app/webpush.php';
require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/migrations.php';

$GLOBALS['results'] = ['ok' => 0, 'fail' => 0];

function test(string $name, callable $fn): void
{
    try {
        $fn();
        $GLOBALS['results']['ok']++;
        echo "  OK     $name\n";
    } catch (Throwable $e) {
        $GLOBALS['results']['fail']++;
        echo "  ECHEC  $name\n         " . $e->getMessage() . "\n";
    }
}

function eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg !== '' ? "$msg : " : '')
            . 'attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true));
    }
}

function ok(bool $condition, string $msg = 'la condition est fausse'): void
{
    if (!$condition) throw new RuntimeException($msg);
}

foreach (glob(__DIR__ . '/*_test.php') as $file) {
    echo "\n" . basename($file) . "\n";
    require $file;
}

$r = $GLOBALS['results'];
echo "\n{$r['ok']} test(s) réussi(s), {$r['fail']} échec(s)\n";
exit($r['fail'] > 0 ? 1 : 0);
