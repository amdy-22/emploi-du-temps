<?php
declare(strict_types=1);
// Exporte toutes les données de l'utilisateur connecté dans un fichier JSON
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

function rows(string $sql, array $params): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

$data = [
    'export'     => ['application' => app_name(), 'date' => date(DATE_ATOM), 'version' => 1],
    'profil'     => rows('SELECT name, email, week_start_hour, week_end_hour, email_verified_at, created_at, last_login_at
                          FROM users WHERE id = ?', [$uid])[0] ?? null,
    'categories' => rows('SELECT id, name, color FROM categories WHERE user_id = ? ORDER BY name', [$uid]),
    'creneaux'   => rows('SELECT id, category_id, parent_id, original_date, title, location, notes, start_date, start_time,
                                 end_time, end_offset_days, recurrence, weekdays, week_interval, repeat_until,
                                 reminder_minutes, created_at, updated_at
                          FROM events WHERE user_id = ? ORDER BY start_date, start_time', [$uid]),
    'occurrences_supprimees' => rows('SELECT x.event_id, x.exception_date FROM event_exceptions x
                                      JOIN events e ON e.id = x.event_id WHERE e.user_id = ? ORDER BY x.exception_date', [$uid]),
    'taches'     => rows('SELECT id, event_id, occ_date, title, due_date, done_at, created_at
                          FROM tasks WHERE user_id = ? ORDER BY id', [$uid]),
    'cles_api'   => rows('SELECT name, created_at, last_used_at FROM api_tokens WHERE user_id = ? ORDER BY id', [$uid]),
];

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="mes-donnees-' . date('Y-m-d') . '.json"');
header('Cache-Control: no-store');
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
