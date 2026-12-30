<?php
declare(strict_types=1);
// Met la base à jour : applique seulement les fichiers sql/migration_vN.sql pas encore passés.
// À lancer après chaque « git pull » :   php cron/migrate.php
// Faites une sauvegarde avant (php cron/backup.php).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement.');
}
require __DIR__ . '/../app/bootstrap.php';

try {
    [$from, $to, $applied] = run_migrations(fn(string $m) => print("  $m\n"));
} catch (Throwable $e) {
    fwrite(STDERR, 'Échec de la migration : ' . $e->getMessage() . "\n");
    exit(1);
}
echo $applied
    ? 'Base mise à jour : version ' . $from . ' → ' . $to . ' (' . implode(', ', $applied) . ").\n"
    : "Base déjà à jour (version $to).\n";
