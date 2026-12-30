<?php
declare(strict_types=1);

/** Durée maximale d'un créneau sur plusieurs jours (en jours après le jour de début). */
const MAX_SPAN_DAYS = 14;
/* ---------- Quotas par compte (protègent le serveur d'un usage abusif, l'API comprise) ---------- */

const QUOTAS = ['events' => 20000, 'tasks' => 5000, 'categories' => 200];
const QUOTA_LABELS = ['events' => 'créneaux', 'tasks' => 'tâches', 'categories' => 'catégories'];

final class QuotaExceeded extends RuntimeException {}

/** Vérifie qu'on peut encore ajouter $adding éléments ; lève QuotaExceeded sinon. */
function quota_check(int $uid, string $what, int $adding = 1): void
{
    $st = db()->prepare("SELECT COUNT(*) FROM $what WHERE user_id = ?");   // $what : clé de QUOTAS
    $st->execute([$uid]);
    $max = (int)config('quotas.' . $what, QUOTAS[$what]);   // réglable dans config.php
    if ((int)$st->fetchColumn() + $adding > $max) {
        throw new QuotaExceeded('Limite atteinte : ' . number_format($max, 0, ',', ' ') . ' '
            . QUOTA_LABELS[$what] . ' par compte. Supprimez-en d\'anciens pour en ajouter.');
    }
}

/** Horizon de recherche des conflits pour une série sans date de fin. */
const CONFLICT_HORIZON_WEEKS = 26;

/* ======================================================================
   Catégories
   ====================================================================== */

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

function find_or_create_category(int $uid, string $name): ?int
{
    $name = mb_substr(trim($name), 0, 60);
    if ($name === '') return null;
    $st = db()->prepare('SELECT id FROM categories WHERE user_id = ? AND name = ?');
    $st->execute([$uid, $name]);
    if ($id = $st->fetchColumn()) return (int)$id;
    $palette = ['#4f46e5', '#0891b2', '#d97706', '#16a34a', '#db2777', '#7c3aed', '#dc2626', '#0d9488'];
    quota_check($uid, 'categories');
    db()->prepare('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)')
        ->execute([$uid, $name, $palette[random_int(0, count($palette) - 1)]]);
    return (int)db()->lastInsertId();
}

/* ======================================================================
   Créneaux : lecture, validation, écriture
   ====================================================================== */

function find_event(int $uid, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM events WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}

/**
 * Valide les données d'un formulaire (ou de l'API / de l'import).
 * Clés attendues : title, location, notes, start_date, start_time, end_date (facultatif),
 * end_time, category_id, weekly, weekdays[], week_interval, repeat_until, reminder_minutes.
 * Retourne [données nettoyées, erreurs].
 */
function validate_event(int $uid, array $in): array
{
    $errors = [];
    $str = fn($k) => is_scalar($in[$k] ?? null) ? trim((string)$in[$k]) : '';

    $title = $str('title');
    $location = $str('location');
    $notes = $str('notes');
    $date = parse_date($str('start_date'));
    $endDate = $str('end_date') !== '' ? parse_date($str('end_date')) : $date;
    $start = parse_time($str('start_time'));
    $end = parse_time($str('end_time'));
    $catId = (int)$str('category_id');
    $weekly = !empty($in['weekly']);
    $days = array_values(array_unique(array_filter(
        array_map('intval', (array)($in['weekdays'] ?? [])),
        fn($d) => $d >= 1 && $d <= 7
    )));
    sort($days);
    $interval = (int)($str('week_interval') ?: 1);
    $until = $str('repeat_until') !== '' ? parse_date($str('repeat_until')) : null;
    $reminder = $str('reminder_minutes') !== '' ? (int)$str('reminder_minutes') : null;

    if ($title === '' || mb_strlen($title) > 150) $errors['title'] = 'Le titre est obligatoire (150 caractères max).';
    if (mb_strlen($location) > 150) $errors['location'] = 'Lieu trop long (150 caractères max).';
    if (mb_strlen($notes) > 5000) $errors['notes'] = 'Notes trop longues.';
    if (!$date) $errors['start_date'] = 'Date de début invalide.';
    if (!$endDate) $errors['end_date'] = 'Date de fin invalide.';
    if (!$start) $errors['start_time'] = 'Heure de début invalide.';
    if (!$end) $errors['end_time'] = 'Heure de fin invalide.';

    $offset = 0;
    if ($date && $endDate) {
        $offset = days_between($date->format('Y-m-d'), $endDate->format('Y-m-d'));
        if ($offset < 0) {
            $errors['end_date'] = 'La date de fin doit être le même jour ou après la date de début.';
        } elseif ($offset > MAX_SPAN_DAYS) {
            $errors['end_date'] = 'Un créneau ne peut pas durer plus de ' . MAX_SPAN_DAYS . ' jours.';
        } elseif ($offset === 0 && $start && $end && minutes($end) <= minutes($start)) {
            $errors['end_time'] = "L'heure de fin doit être après l'heure de début (ou choisissez une date de fin au lendemain).";
        }
    }
    if ($catId && !find_category($uid, $catId)) $errors['category_id'] = 'Catégorie inconnue.';
    if ($reminder !== null && !array_key_exists($reminder, REMINDER_CHOICES)) $errors['reminder_minutes'] = 'Rappel invalide.';
    if ($weekly) {
        if (!$days) $errors['weekdays'] = 'Choisissez au moins un jour.';
        if ($interval < 1 || $interval > 4) $errors['week_interval'] = 'Fréquence invalide.';
        if ($str('repeat_until') !== '' && !$until) $errors['repeat_until'] = 'Date de fin de répétition invalide.';
        if ($until && $date && $until < $date) $errors['repeat_until'] = 'La répétition doit se terminer après la date de début.';
    }

    $data = [
        'title'            => $title,
        'location'         => $location !== '' ? $location : null,
        'notes'            => $notes !== '' ? $notes : null,
        'start_date'       => $date?->format('Y-m-d') ?? $str('start_date'),
        'end_date'         => $endDate?->format('Y-m-d') ?? $str('end_date'),
        'start_time'       => $start ?? $str('start_time'),
        'end_time'         => $end ?? $str('end_time'),
        'end_offset_days'  => max(0, $offset),
        'category_id'      => $catId ?: null,
        'recurrence'       => $weekly ? 'weekly' : 'none',
        'weekdays'         => $weekly ? implode(',', $days) : null,
        'week_interval'    => $weekly ? max(1, min(4, $interval)) : 1,
        'repeat_until'     => $weekly && $until ? $until->format('Y-m-d') : null,
        'reminder_minutes' => $reminder,
    ];
    return [$data, $errors];
}

const EVENT_COLS = ['title', 'location', 'notes', 'start_date', 'start_time', 'end_time', 'end_offset_days',
                    'category_id', 'recurrence', 'weekdays', 'week_interval', 'repeat_until', 'reminder_minutes'];

function save_event(int $uid, array $d, ?int $id = null): int
{
    $vals = array_map(fn($c) => $d[$c] ?? null, EVENT_COLS);
    if ($id) {
        $set = implode(', ', array_map(fn($c) => "$c = ?", EVENT_COLS));
        db()->prepare("UPDATE events SET $set WHERE id = ? AND user_id = ?")->execute([...$vals, $id, $uid]);
        return $id;
    }
    quota_check($uid, 'events');
    $cols = [...EVENT_COLS, 'parent_id', 'original_date'];
    $vals[] = $d['parent_id'] ?? null;
    $vals[] = $d['original_date'] ?? null;
    $place = implode(', ', array_fill(0, count($cols), '?'));
    db()->prepare('INSERT INTO events (user_id, ' . implode(', ', $cols) . ") VALUES (?, $place)")
        ->execute([$uid, ...$vals]);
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
    db()->prepare('INSERT IGNORE INTO event_exceptions (event_id, exception_date) VALUES (?, ?)')
        ->execute([$eventId, $date]);
    return true;
}

/** Modifie une seule occurrence d'une série : elle devient un créneau ponctuel rattaché à la série. */
function detach_occurrence(int $uid, array $parent, string $occDate, array $data): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        add_exception($uid, (int)$parent['id'], $occDate);
        $data['recurrence'] = 'none';
        $data['weekdays'] = null;
        $data['week_interval'] = 1;
        $data['repeat_until'] = null;
        $data['parent_id'] = (int)$parent['id'];
        $data['original_date'] = $occDate;
        $id = save_event($uid, $data);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Annule la modification d'une occurrence : on supprime la copie et on rétablit la date dans la série. */
function restore_occurrence(int $uid, array $child): void
{
    if (!$child['parent_id']) return;
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM event_exceptions WHERE event_id = ? AND exception_date = ?')
        ->execute([$child['parent_id'], $child['original_date']]);
    delete_event($uid, (int)$child['id']);
    $pdo->commit();
}

/* ======================================================================
   Développement des séries en occurrences
   ====================================================================== */

/** Charge les créneaux susceptibles d'avoir une occurrence entre $f et $t (inclus). */
function load_event_rows(string $where, array $params, string $f, string $t): array
{
    $fx = (new DateTimeImmutable($f))->modify('-' . MAX_SPAN_DAYS . ' days')->format('Y-m-d');
    $st = db()->prepare(
        "SELECT e.*, c.name AS category_name, c.color AS category_color
           FROM events e
           LEFT JOIN categories c ON c.id = e.category_id
          WHERE ($where)
            AND (
                 (e.recurrence = 'none'   AND e.start_date BETWEEN :fx1 AND :t1)
              OR (e.recurrence = 'weekly' AND e.start_date <= :t2
                  AND (e.repeat_until IS NULL OR e.repeat_until >= :fx2))
            )"
    );
    $st->execute($params + ['fx1' => $fx, 't1' => $t, 't2' => $t, 'fx2' => $fx]);
    return $st->fetchAll();
}

/**
 * Transforme des lignes "events" en occurrences concrètes qui touchent [$f, $t].
 * Chaque occurrence = la ligne + occ_date, start_dt, end_dt (DateTimeImmutable), minutes.
 */
function expand_rows(array $rows, string $f, string $t): array
{
    $fx = (new DateTimeImmutable($f))->modify('-' . MAX_SPAN_DAYS . ' days')->format('Y-m-d');
    $rangeStart = new DateTimeImmutable($f . ' 00:00');
    $rangeEnd = (new DateTimeImmutable($t . ' 00:00'))->modify('+1 day');

    $exceptions = [];
    $ids = array_values(array_filter(array_map(
        fn($r) => $r['recurrence'] === 'weekly' ? (int)($r['id'] ?? 0) : 0, $rows)));
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $sx = db()->prepare("SELECT event_id, exception_date FROM event_exceptions
                              WHERE event_id IN ($in) AND exception_date BETWEEN ? AND ?");
        $sx->execute([...$ids, $fx, $t]);
        foreach ($sx->fetchAll() as $x) {
            $exceptions[$x['event_id']][$x['exception_date']] = true;
        }
    }

    $out = [];
    foreach ($rows as $ev) {
        $ev['color'] = ($ev['category_color'] ?? null) ?: '#64748b';
        $offset = (int)($ev['end_offset_days'] ?? 0);

        $dates = [];
        if ($ev['recurrence'] === 'none') {
            $dates[] = $ev['start_date'];
        } else {
            $days = array_map('intval', explode(',', (string)$ev['weekdays']));
            $interval = max(1, (int)($ev['week_interval'] ?? 1));
            $firstMonday = monday_of(new DateTimeImmutable($ev['start_date']));
            $from = max($fx, $ev['start_date']);
            $to = $ev['repeat_until'] ? min($t, $ev['repeat_until']) : $t;
            for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
                $key = $d->format('Y-m-d');
                if (!in_array((int)$d->format('N'), $days, true)) continue;
                if (!empty($exceptions[$ev['id'] ?? 0][$key])) continue;
                if ($interval > 1) {
                    $weeks = intdiv(days_between($firstMonday->format('Y-m-d'), monday_of($d)->format('Y-m-d')), 7);
                    if ($weeks % $interval !== 0) continue;
                }
                $dates[] = $key;
            }
        }

        foreach ($dates as $occ) {
            $s = new DateTimeImmutable($occ . ' ' . hm($ev['start_time']));
            $e = (new DateTimeImmutable($occ . ' ' . hm($ev['end_time'])))->modify("+$offset days");
            if ($e <= $rangeStart || $s >= $rangeEnd) continue;
            $out[] = $ev + [
                'occ_date' => $occ,
                'start_dt' => $s,
                'end_dt'   => $e,
                'minutes'  => (int)(($e->getTimestamp() - $s->getTimestamp()) / 60),
            ];
        }
    }

    usort($out, fn($a, $b) => [$a['start_dt'], $a['end_dt']] <=> [$b['start_dt'], $b['end_dt']]);
    return $out;
}

/** Toutes les occurrences d'un utilisateur qui touchent la période [$from, $to] (dates incluses). */
function occurrences_between(int $uid, DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $f = $from->format('Y-m-d');
    $t = $to->format('Y-m-d');
    return expand_rows(load_event_rows('e.user_id = :uid', ['uid' => $uid], $f, $t), $f, $t);
}

/**
 * Découpe les occurrences en segments par jour (un créneau 22h-6h donne 2 segments).
 * Retourne ['Y-m-d' => [segments triés]] ; chaque segment a seg_start / seg_end en minutes (0-1440).
 */
function occurrences_by_day(array $occs, DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $f = $from->format('Y-m-d');
    $t = $to->format('Y-m-d');
    $out = [];
    foreach ($occs as $o) {
        $sd = $o['start_dt']->format('Y-m-d');
        $ed = $o['end_dt']->format('Y-m-d');
        for ($d = new DateTimeImmutable(max($sd, $f)); $d->format('Y-m-d') <= min($ed, $t); $d = $d->modify('+1 day')) {
            $k = $d->format('Y-m-d');
            $segStart = $k === $sd ? minutes($o['start_dt']->format('H:i')) : 0;
            $segEnd = $k === $ed ? minutes($o['end_dt']->format('H:i')) : 1440;
            if ($segEnd <= $segStart) continue;
            $out[$k][] = $o + [
                'seg_date' => $k, 'seg_start' => $segStart, 'seg_end' => $segEnd,
                'cont_before' => $k > $sd, 'cont_after' => $k < $ed,
            ];
        }
    }
    foreach ($out as &$list) {
        usort($list, fn($a, $b) => [$a['seg_start'], $a['seg_end']] <=> [$b['seg_start'], $b['seg_end']]);
    }
    unset($list);
    return $out;
}

/**
 * Place les segments qui se chevauchent côte à côte.
 * Ajoute 'lane' (colonne) et 'lanes' (nombre de colonnes du groupe).
 */
function layout_day(array $segments): array
{
    $clusters = [];
    $cur = [];
    $curEnd = -1;
    foreach ($segments as $s) {
        if ($cur && $s['seg_start'] >= $curEnd) {
            $clusters[] = $cur;
            $cur = [];
            $curEnd = -1;
        }
        $cur[] = $s;
        $curEnd = max($curEnd, $s['seg_end']);
    }
    if ($cur) $clusters[] = $cur;

    $out = [];
    foreach ($clusters as $ci => $cluster) {
        $laneEnds = [];
        foreach ($cluster as $i => $s) {
            $lane = null;
            foreach ($laneEnds as $l => $end) {
                if ($s['seg_start'] >= $end) { $lane = $l; break; }
            }
            if ($lane === null) $lane = count($laneEnds);
            $laneEnds[$lane] = $s['seg_end'];
            $cluster[$i]['lane'] = $lane;
        }
        foreach ($cluster as $s) {
            $s['lanes'] = count($laneEnds);
            $s['cluster'] = $ci;
            $out[] = $s;
        }
    }
    return $out;
}

/**
 * Limite le nombre de colonnes côte à côte (résultat de layout_day) : au-delà de $max,
 * les créneaux des dernières colonnes sont remplacés par un badge « +N » qui ouvre la vue Jour.
 * Retourne [segments affichés, badges] ; un badge = ['lane', 'lanes', 'seg_start', 'seg_end', 'count'].
 */
function collapse_lanes(array $segments, int $max): array
{
    $byCluster = [];
    foreach ($segments as $s) $byCluster[$s['cluster'] ?? 0][] = $s;
    $shown = [];
    $badges = [];
    foreach ($byCluster as $list) {
        if (($list[0]['lanes'] ?? 1) <= $max) {
            array_push($shown, ...$list);
            continue;
        }
        $hidden = [];
        foreach ($list as $s) {
            if ($s['lane'] < $max - 1) {
                $s['lanes'] = $max;
                $shown[] = $s;
            } else {
                $hidden[] = $s;
            }
        }
        $badges[] = [
            'lane' => $max - 1, 'lanes' => $max, 'count' => count($hidden),
            'seg_start' => min(array_column($hidden, 'seg_start')),
            'seg_end' => max(array_column($hidden, 'seg_end')),
        ];
    }
    return [$shown, $badges];
}

/* ======================================================================
   Conflits
   ====================================================================== */

/**
 * Cherche les créneaux existants qui chevauchent $data (données validées).
 * $ignoreId : créneau en cours de modification (toutes ses occurrences sont ignorées).
 * $ignoreOcc : [id série, date] d'une occurrence qu'on est en train de remplacer.
 */
function find_conflicts(int $uid, array $data, ?int $ignoreId = null, ?array $ignoreOcc = null): array
{
    $start = new DateTimeImmutable($data['start_date']);
    if ($data['recurrence'] === 'weekly') {
        $limit = $start->modify('+' . CONFLICT_HORIZON_WEEKS . ' weeks');
        $end = $data['repeat_until'] ? min($limit, new DateTimeImmutable($data['repeat_until'])) : $limit;
    } else {
        $end = $start;
    }
    $end = $end->modify('+' . (int)$data['end_offset_days'] . ' days');

    $mine = expand_rows([$data + ['id' => 0]], $start->format('Y-m-d'), $end->format('Y-m-d'));
    if (!$mine) return [];
    $others = array_filter(
        occurrences_between($uid, $start, $end),
        function ($o) use ($ignoreId, $ignoreOcc) {
            if ($ignoreId && (int)$o['id'] === $ignoreId) return false;
            if ($ignoreOcc && (int)$o['id'] === (int)$ignoreOcc[0] && $o['occ_date'] === $ignoreOcc[1]) return false;
            return true;
        }
    );

    $found = [];
    foreach ($mine as $m) {
        foreach ($others as $o) {
            if ($o['start_dt'] < $m['end_dt'] && $m['start_dt'] < $o['end_dt']) {
                $found[$o['id'] . '|' . $o['occ_date']] = $o;
            }
        }
    }
    usort($found, fn($a, $b) => $a['start_dt'] <=> $b['start_dt']);
    return array_values($found);
}

/* ======================================================================
   Glisser-déposer
   ====================================================================== */

/**
 * Déplace / redimensionne une occurrence (créneaux sur une seule journée).
 * $scope : 'occurrence' ou 'series' (pour les séries).
 * Retourne ['ok' => bool, 'error' => ?string, 'conflicts' => int].
 */
function move_event(int $uid, array $ev, string $occDate, string $scope, string $newDate, int $startMin, int $endMin): array
{
    if ((int)$ev['end_offset_days'] !== 0) {
        return ['ok' => false, 'error' => 'Les créneaux sur plusieurs jours se modifient depuis le formulaire.'];
    }
    if (!parse_date($newDate) || !parse_date($occDate)) return ['ok' => false, 'error' => 'Date invalide.'];
    if ($startMin < 0 || $startMin > 1425 || $endMin <= $startMin || $endMin > 1440) {
        return ['ok' => false, 'error' => 'Horaire invalide.'];
    }
    $data = $ev;
    $data['start_time'] = minutes_to_hm($startMin);
    $data['end_time'] = $endMin === 1440 ? '00:00' : minutes_to_hm($endMin);
    $data['end_offset_days'] = $endMin === 1440 ? 1 : 0;

    if ($ev['recurrence'] === 'none') {
        $data['start_date'] = $newDate;
        save_event($uid, $data, (int)$ev['id']);
        $check = $data;
        $ignore = (int)$ev['id'];
    } elseif ($scope === 'occurrence') {
        $data['start_date'] = $newDate;
        $newId = detach_occurrence($uid, $ev, $occDate, $data);
        $check = $data + ['recurrence' => 'none'];
        $check['recurrence'] = 'none';
        $check['repeat_until'] = null;
        $ignore = $newId;
    } else {
        $delta = days_between($occDate, $newDate);
        $data['start_date'] = (new DateTimeImmutable($ev['start_date']))->modify("$delta days")->format('Y-m-d');
        $data['weekdays'] = implode(',', array_map(
            fn($d) => (((int)$d - 1 + $delta) % 7 + 7) % 7 + 1,
            explode(',', (string)$ev['weekdays'])
        ));
        $days = explode(',', $data['weekdays']);
        sort($days);
        $data['weekdays'] = implode(',', $days);
        if ($ev['repeat_until']) {
            $data['repeat_until'] = (new DateTimeImmutable($ev['repeat_until']))->modify("$delta days")->format('Y-m-d');
        }
        save_event($uid, $data, (int)$ev['id']);
        // On ne vérifie que l'occurrence déplacée, pour une réponse rapide
        $check = $data;
        $check['start_date'] = $newDate;
        $check['recurrence'] = 'none';
        $check['repeat_until'] = null;
        $ignore = (int)$ev['id'];
    }
    return ['ok' => true, 'error' => null, 'conflicts' => count(find_conflicts($uid, $check, $ignore))];
}

/* ======================================================================
   Libellés
   ====================================================================== */

function recurrence_label(array $ev): string
{
    if ($ev['recurrence'] !== 'weekly') return '';
    $days = array_map(fn($d) => JOURS_COURTS[(int)$d], explode(',', (string)$ev['weekdays']));
    $freq = match ((int)$ev['week_interval']) {
        2 => 'Une semaine sur deux',
        3 => 'Une semaine sur trois',
        4 => 'Une semaine sur quatre',
        default => 'Chaque semaine',
    };
    $s = $freq . ' : ' . implode(', ', $days);
    if ($ev['repeat_until']) $s .= " (jusqu'au " . date_fr(new DateTimeImmutable($ev['repeat_until']), false) . ')';
    return $s;
}

/** "08:00 – 10:00" ou "22:00 → mar 15 déc. 06:00" pour un créneau sur plusieurs jours. */
function occ_time_label(array $o): string
{
    $s = $o['start_dt']->format('H:i');
    if ($o['start_dt']->format('Y-m-d') === $o['end_dt']->format('Y-m-d')) {
        return $s . ' – ' . $o['end_dt']->format('H:i');
    }
    return $s . ' → ' . date_short($o['end_dt']) . ' ' . $o['end_dt']->format('H:i');
}

/* ======================================================================
   Copie de semaine
   ====================================================================== */

/**
 * Copie les créneaux ponctuels d'une semaine vers la semaine suivante.
 * Les séries ne sont pas copiées : elles se répètent déjà toutes seules.
 * Un créneau identique déjà présent (même titre, jour et heures) n'est pas dupliqué.
 * Retourne le nombre de créneaux copiés.
 */
function copy_week(int $uid, DateTimeImmutable $monday): int
{
    $from = $monday->format('Y-m-d');
    $to = $monday->modify('+6 days')->format('Y-m-d');
    $st = db()->prepare("SELECT * FROM events WHERE user_id = ? AND recurrence = 'none' AND parent_id IS NULL
                          AND start_date BETWEEN ? AND ? ORDER BY start_date, start_time");
    $st->execute([$uid, $from, $to]);
    $exists = db()->prepare('SELECT 1 FROM events WHERE user_id = ? AND title = ? AND start_date = ? AND start_time = ? AND end_time = ?');

    $todo = [];
    foreach ($st->fetchAll() as $ev) {
        $ev['start_date'] = (new DateTimeImmutable($ev['start_date']))->modify('+7 days')->format('Y-m-d');
        $exists->execute([$uid, $ev['title'], $ev['start_date'], $ev['start_time'], $ev['end_time']]);
        if (!$exists->fetchColumn()) $todo[] = $ev;
    }
    quota_check($uid, 'events', count($todo));   // tout ou rien
    foreach ($todo as $ev) save_event($uid, $ev);
    return count($todo);
}
