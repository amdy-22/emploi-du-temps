<?php
declare(strict_types=1);
// Copie les créneaux ponctuels de la semaine affichée vers la semaine suivante
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

if (!is_post()) redirect('week');
csrf_check();

$monday = monday_of(parse_date(input('date')) ?? new DateTimeImmutable('today'));
$n = copy_week((int)$user['id'], $monday);
flash($n ? 'success' : 'info', $n
    ? "$n créneau(x) copié(s) vers la semaine suivante."
    : "Aucun créneau ponctuel à copier (les créneaux récurrents se répètent déjà d'une semaine à l'autre).");
redirect('week?date=' . $monday->modify('+7 days')->format('Y-m-d'));
