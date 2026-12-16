<?php
declare(strict_types=1);

/* ---------- Catégories ---------- */

function get_categories(int $uid): array
{
    $st = db()->prepare('SELECT id, name, color FROM categories WHERE user_id = ? ORDER BY name');
    $st->execute([$uid]);
    return $st->fetchAll();
}

function find_category(int $uid, int $id): ?array
{
    $st = db()->prepare('SELECT id, name, color FROM categories WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}

/* ---------- Événements ---------- */

function find_event(int $uid, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM events WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}

/**
 * Valide les données du formulaire.
 * Retourne [données nettoyées, erreurs].
 */
function validate_event(int $uid, array $in): array
{
    $errors = [];
    $title = trim((string)($in['title'] ?? ''));
    $location = trim((string)($in['location'] ?? ''));
    $notes = trim((string)($in['notes'] ?? ''));
    $date = parse_date($in['start_date'] ?? null);
    $start = parse_time($in['start_time'] ?? null);
    $end = parse_time($in['end_time'] ?? null);
    $catId = (int)($in['category_id'] ?? 0);
    $weekly = !empty($in['weekly']);
    $days = array_values(array_unique(array_filter(
        array_map('intval', (array)($in['weekdays'] ?? [])),
        fn($d) => $d >= 1 && $d <= 7
    )));
    sort($days);
    $until = ($in['repeat_until'] ?? '') !== '' ? parse_date($in['repeat_until']) : null;

    if ($title === '' || mb_strlen($title) > 150) $errors['title'] = 'Le titre est obligatoire (150 caractères max).';
    if (mb_strlen($location) > 150) $errors['location'] = 'Lieu trop long (150 caractères max).';
    if (mb_strlen($notes) > 5000) $errors['notes'] = 'Notes trop longues.';
    if (!$date) $errors['start_date'] = 'Date invalide.';
    if (!$start) $errors['start_time'] = 'Heure de début invalide.';
    if (!$end) $errors['end_time'] = 'Heure de fin invalide.';
    if ($start && $end && minutes($end) <= minutes($start)) {
        $errors['end_time'] = "L'heure de fin doit être après l'heure de début.";
    }
    if ($catId && !find_category($uid, $catId)) $errors['category_id'] = 'Catégorie inconnue.';
    if ($weekly) {
        if (!$days) $errors['weekdays'] = 'Choisissez au moins un jour.';
        if (($in['repeat_until'] ?? '') !== '' && !$until) $errors['repeat_until'] = 'Date de fin invalide.';
        if ($until && $date && $until < $date) $errors['repeat_until'] = 'La date de fin doit être après la date de début.';
    }

    $data = [
        'title'        => $title,
        'location'     => $location !== '' ? $location : null,
        'notes'        => $notes !== '' ? $notes : null,
        'start_date'   => $date?->format('Y-m-d') ?? ($in['start_date'] ?? ''),
        'start_time'   => $start ?? ($in['start_time'] ?? ''),
        'end_time'     => $end ?? ($in['end_time'] ?? ''),
        'category_id'  => $catId ?: null,
        'recurrence'   => $weekly ? 'weekly' : 'none',
        'weekdays'     => $weekly ? implode(',', $days) : null,
        'repeat_until' => $weekly && $until ? $until->format('Y-m-d') : null,
    ];
    return [$data, $errors];
}

function save_event(int $uid, array $d, ?int $id = null): int
{
    $cols = ['title', 'location', 'notes', 'start_date', 'start_time', 'end_time',
             'category_id', 'recurrence', 'weekdays', 'repeat_until'];
    $vals = array_map(fn($c) => $d[$c], $cols);

    if ($id) {
        $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
        $st = db()->prepare("UPDATE events SET $set WHERE id = ? AND user_id = ?");
        $st->execute([...$vals, $id, $uid]);
        return $id;
    }
    $place = implode(', ', array_fill(0, count($cols), '?'));
    $st = db()->prepare('INSERT INTO events (user_id, ' . implode(', ', $cols) . ") VALUES (?, $place)");
    $st->execute([$uid, ...$vals]);
    return (int)db()->lastInsertId();
}

function delete_event(int $uid, int $id): bool
{
    $st = db()->prepare('DELETE FROM events WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->rowCount() > 0;
}

function add_exception(int $uid, int $eventId, string $date): bool
{
    if (!find_event($uid, $eventId) || !parse_date($date)) return false;
    $st = db()->prepare('INSERT IGNORE INTO event_exceptions (event_id, exception_date) VALUES (?, ?)');
    $st->execute([$eventId, $date]);
    return true;
}

/**
 * Développe les événements (ponctuels + récurrents) entre deux dates incluses.
 * Retourne un tableau ['Y-m-d' => [occurrences triées par heure]].
 */
function occurrences_between(int $uid, DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $f = $from->format('Y-m-d');
    $t = $to->format('Y-m-d');

    $st = db()->prepare(
        "SELECT e.*, c.name AS category_name, c.color AS category_color
           FROM events e
           LEFT JOIN categories c ON c.id = e.category_id
          WHERE e.user_id = :uid
            AND (
                 (e.recurrence = 'none'   AND e.start_date BETWEEN :f1 AND :t1)
              OR (e.recurrence = 'weekly' AND e.start_date <= :t2
                  AND (e.repeat_until IS NULL OR e.repeat_until >= :f2))
            )"
    );
    $st->execute(['uid' => $uid, 'f1' => $f, 't1' => $t, 't2' => $t, 'f2' => $f]);
    $events = $st->fetchAll();

    // Exceptions des événements récurrents
    $exceptions = [];
    $ids = array_column(array_filter($events, fn($e) => $e['recurrence'] === 'weekly'), 'id');
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $sx = db()->prepare("SELECT event_id, exception_date FROM event_exceptions
                              WHERE event_id IN ($in) AND exception_date BETWEEN ? AND ?");
        $sx->execute([...$ids, $f, $t]);
        foreach ($sx->fetchAll() as $x) {
            $exceptions[$x['event_id']][$x['exception_date']] = true;
        }
    }

    $out = [];
    foreach ($events as $ev) {
        $ev['color'] = $ev['category_color'] ?: '#64748b';
        if ($ev['recurrence'] === 'none') {
            $out[$ev['start_date']][] = $ev + ['occ_date' => $ev['start_date']];
            continue;
        }
        $days = array_map('intval', explode(',', (string)$ev['weekdays']));
        $start = max($f, $ev['start_date']);
        $end = $ev['repeat_until'] ? min($t, $ev['repeat_until']) : $t;
        for ($d = new DateTimeImmutable($start); $d->format('Y-m-d') <= $end; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            if (in_array((int)$d->format('N'), $days, true) && empty($exceptions[$ev['id']][$key])) {
                $out[$key][] = $ev + ['occ_date' => $key];
            }
        }
    }

    foreach ($out as &$list) {
        usort($list, fn($a, $b) => [$a['start_time'], $a['end_time']] <=> [$b['start_time'], $b['end_time']]);
    }
    unset($list);
    return $out;
}

/**
 * Place les événements qui se chevauchent côte à côte.
 * Ajoute 'lane' (colonne) et 'lanes' (nombre de colonnes du groupe).
 */
function layout_day(array $events): array
{
    $clusters = [];
    $cur = [];
    $curEnd = -1;
    foreach ($events as $ev) {
        $s = minutes($ev['start_time']);
        if ($cur && $s >= $curEnd) {
            $clusters[] = $cur;
            $cur = [];
            $curEnd = -1;
        }
        $cur[] = $ev;
        $curEnd = max($curEnd, minutes($ev['end_time']));
    }
    if ($cur) $clusters[] = $cur;

    $out = [];
    foreach ($clusters as $cluster) {
        $laneEnds = [];
        foreach ($cluster as $i => $ev) {
            $s = minutes($ev['start_time']);
            $e = minutes($ev['end_time']);
            $lane = null;
            foreach ($laneEnds as $l => $end) {
                if ($s >= $end) { $lane = $l; break; }
            }
            if ($lane === null) $lane = count($laneEnds);
            $laneEnds[$lane] = $e;
            $cluster[$i]['lane'] = $lane;
        }
        foreach ($cluster as $ev) {
            $ev['lanes'] = count($laneEnds);
            $out[] = $ev;
        }
    }
    return $out;
}

/** Résumé lisible de la récurrence. */
function recurrence_label(array $ev): string
{
    if ($ev['recurrence'] !== 'weekly') return '';
    $days = array_map(fn($d) => JOURS_COURTS[(int)$d], explode(',', (string)$ev['weekdays']));
    $s = 'Chaque semaine : ' . implode(', ', $days);
    if ($ev['repeat_until']) $s .= ' (jusqu\'au ' . date_fr(new DateTimeImmutable($ev['repeat_until']), false) . ')';
    return $s;
}
