<?php
declare(strict_types=1);

/**
 * Migrations de la base : chaque fichier sql/migration_vN.sql fait passer la base de la
 * version N-1 à N. La table schema_version retient la version atteinte ; php cron/migrate.php
 * n'applique que les fichiers manquants.
 */

/** Version attendue par le code : le plus grand N de sql/migration_vN.sql. */
function schema_target_version(): int
{
    $max = 1;
    foreach (glob(dirname(__DIR__) . '/sql/migration_v*.sql') ?: [] as $f) {
        if (preg_match('/migration_v(\d+)\.sql$/', $f, $m)) $max = max($max, (int)$m[1]);
    }
    return $max;
}

function db_table_exists(string $table): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $st->execute([$table]);
    return (bool)$st->fetchColumn();
}

function db_column_exists(string $table, string $column): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.columns
                          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $st->execute([$table, $column]);
    return (bool)$st->fetchColumn();
}

/**
 * Version actuelle de la base. Une base installée avant l'arrivée de schema_version
 * est reconnue à ce que chaque migration a ajouté.
 */
function schema_current_version(): int
{
    if (db_table_exists('schema_version')) {
        $v = db()->query('SELECT MAX(version) FROM schema_version')->fetchColumn();
        if ($v !== null && $v !== false) return (int)$v;
    }
    if (!db_table_exists('users')) return 0;                          // base vide
    if (db_table_exists('admin_views')) return 8;
    if (db_table_exists('login_known_ips')) return 7;
    if (db_table_exists('api_rate') && db_table_exists('app_log')) return 6;
    if (db_column_exists('users', 'session_version')) return 5;
    if (db_table_exists('push_subscriptions')) return 4;
    if (db_column_exists('users', 'ical_token_hash')) return 3;
    if (db_table_exists('tasks')) return 2;
    return 1;
}

/** Découpe un fichier SQL en requêtes (lignes de commentaire « -- » retirées). */
function sql_statements(string $sql): array
{
    $lines = array_filter(preg_split('/\R/', $sql), fn($l) => !preg_match('/^\s*--/', $l));
    $parts = preg_split('/;\s*(\R|$)/', implode("\n", $lines));
    return array_values(array_filter(array_map('trim', $parts), fn($s) => $s !== ''));
}

/**
 * Applique les migrations manquantes. Retourne [version de départ, version d'arrivée, fichiers appliqués].
 * $log reçoit une ligne par étape.
 */
function run_migrations(?callable $log = null): array
{
    $log ??= fn(string $m) => null;
    $from = schema_current_version();
    if ($from === 0) {
        throw new RuntimeException('Base vide : importez d\'abord sql/schema.sql.');
    }
    db()->exec('CREATE TABLE IF NOT EXISTS schema_version (
        version    INT UNSIGNED PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    db()->prepare('INSERT IGNORE INTO schema_version (version) VALUES (?)')->execute([$from]);

    $applied = [];
    $target = schema_target_version();
    for ($v = $from + 1; $v <= $target; $v++) {
        $file = dirname(__DIR__) . "/sql/migration_v$v.sql";
        if (!is_file($file)) throw new RuntimeException("Fichier manquant : sql/migration_v$v.sql");
        $log("Application de migration_v$v.sql...");
        foreach (sql_statements((string)file_get_contents($file)) as $stmt) {
            db()->exec($stmt);
        }
        db()->prepare('INSERT IGNORE INTO schema_version (version) VALUES (?)')->execute([$v]);
        $applied[] = basename($file);
    }
    return [$from, max($from, $target), $applied];
}
