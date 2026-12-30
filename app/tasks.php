<?php
declare(strict_types=1);

function find_task(int $uid, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM tasks WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}

function create_task(int $uid, string $title, ?string $due, ?int $eventId = null, ?string $occDate = null): ?string
{
    $title = trim($title);
    if ($title === '' || mb_strlen($title) > 200) return 'Le titre de la tâche doit contenir entre 1 et 200 caractères.';
    if ($due !== null && $due !== '' && !parse_date($due)) return 'Date limite invalide.';
    if ($eventId && !find_event($uid, $eventId)) return 'Créneau introuvable.';
    try {
        quota_check($uid, 'tasks');
    } catch (QuotaExceeded $e) {
        return $e->getMessage();
    }
    db()->prepare('INSERT INTO tasks (user_id, event_id, occ_date, title, due_date) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $eventId ?: null, $occDate ?: null, $title, $due ?: null]);
    return null;
}

function toggle_task(int $uid, int $id): bool
{
    $st = db()->prepare('UPDATE tasks SET done_at = IF(done_at IS NULL, NOW(), NULL) WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->rowCount() > 0;
}

function delete_task(int $uid, int $id): bool
{
    $st = db()->prepare('DELETE FROM tasks WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->rowCount() > 0;
}

/** Tâches d'un créneau (et de la date précise pour une série). */
function tasks_for_event(int $uid, int $eventId, ?string $occDate): array
{
    $sql = 'SELECT * FROM tasks WHERE user_id = ? AND event_id = ?';
    $params = [$uid, $eventId];
    if ($occDate) {
        $sql .= ' AND (occ_date = ? OR occ_date IS NULL)';
        $params[] = $occDate;
    }
    $st = db()->prepare($sql . ' ORDER BY done_at IS NOT NULL, due_date IS NULL, due_date, id');
    $st->execute($params);
    return $st->fetchAll();
}

/** Nombre de tâches non faites par occurrence : ['idCréneau|date' => n] et ['idCréneau|' => n]. */
function open_task_counts(int $uid): array
{
    $st = db()->prepare('SELECT event_id, occ_date, COUNT(*) n FROM tasks
                          WHERE user_id = ? AND done_at IS NULL AND event_id IS NOT NULL
                          GROUP BY event_id, occ_date');
    $st->execute([$uid]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[$r['event_id'] . '|' . ($r['occ_date'] ?? '')] = (int)$r['n'];
    }
    return $out;
}

function task_count_for(array $counts, array $occ): int
{
    return ($counts[$occ['id'] . '|' . $occ['occ_date']] ?? 0) + ($counts[$occ['id'] . '|'] ?? 0);
}

/** Tâches ouvertes et récemment terminées, avec le titre du créneau lié. */
function list_tasks(int $uid): array
{
    $st = db()->prepare(
        'SELECT t.*, e.title AS event_title, c.color AS event_color
           FROM tasks t
           LEFT JOIN events e ON e.id = t.event_id
           LEFT JOIN categories c ON c.id = e.category_id
          WHERE t.user_id = ? AND (t.done_at IS NULL OR t.done_at > NOW() - INTERVAL 14 DAY)
          ORDER BY t.done_at IS NOT NULL, t.due_date IS NULL, t.due_date, t.id'
    );
    $st->execute([$uid]);
    return $st->fetchAll();
}

/** Nombre de tâches non faites dont la date limite est passée. */
function overdue_task_count(int $uid): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND done_at IS NULL AND due_date < CURDATE()');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}
