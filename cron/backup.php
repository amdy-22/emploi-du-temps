<?php
declare(strict_types=1);
// Sauvegarde complète de la base dans storage/backups/ (fichier .sql.gz), sans mysqldump.
// Garde les 14 dernières sauvegardes. À planifier une fois par jour :
//   php cron/backup.php
// Restauration : gunzip -c storage/backups/FICHIER.sql.gz | mysql -h HOTE -u UTILISATEUR -p BASE
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement.');
}
require __DIR__ . '/../app/bootstrap.php';

const BACKUPS_KEPT = 14;

$dir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    fwrite(STDERR, "Impossible de créer $dir\n");
    exit(1);
}
$file = $dir . '/edt-' . date('Ymd-His') . '.sql.gz';
$gz = gzopen($file . '.part', 'wb6');

$w = fn(string $s) => gzwrite($gz, $s);
$w("-- Sauvegarde " . app_name() . ' du ' . date('d/m/Y H:i:s') . "\n");
$w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET time_zone = '" . (new DateTimeImmutable())->format('P') . "';\n\n");

$tables = db()->query("SELECT table_name FROM information_schema.tables
                        WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
$rowsTotal = 0;
foreach ($tables as $t) {
    $create = db()->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    $w("DROP TABLE IF EXISTS `$t`;\n$create;\n");
    $st = db()->query("SELECT * FROM `$t`", PDO::FETCH_NUM);
    $batch = [];
    while ($row = $st->fetch()) {
        $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : db()->quote((string)$v), $row)) . ')';
        $rowsTotal++;
        if (count($batch) === 200) {
            $w("INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n");
            $batch = [];
        }
    }
    if ($batch) $w("INSERT INTO `$t` VALUES\n" . implode(",\n", $batch) . ";\n");
    $w("\n");
}
$w("SET FOREIGN_KEY_CHECKS = 1;\n");
gzclose($gz);
rename($file . '.part', $file);   // le fichier n'apparaît qu'une fois complet

// Rotation : on garde les BACKUPS_KEPT plus récentes
$all = glob($dir . '/edt-*.sql.gz') ?: [];
rsort($all);
foreach (array_slice($all, BACKUPS_KEPT) as $old) unlink($old);

$summary = count($tables) . ' tables, ' . $rowsTotal . ' lignes, ' . round(filesize($file) / 1024) . ' Ko';
db()->prepare('INSERT INTO app_state (name, value, updated_at) VALUES (?, ?, NOW())
               ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = NOW()')
    ->execute(['backup', basename($file) . ' (' . $summary . ')']);
echo "Sauvegarde : $file ($summary)\n";
