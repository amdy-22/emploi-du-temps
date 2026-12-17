<?php
// Export iCalendar (.ics) de la semaine affichée
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/ical.php';
$user = require_login();

$ref = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$monday = monday_of($ref);
$sunday = $monday->modify('+6 days');
$occs = occurrences_between((int)$user['id'], $monday, $sunday);

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="emploi-du-temps-' . $monday->format('Y-m-d') . '.ics"');
echo build_ical($occs, app_name() . ' · semaine du ' . date_fr($monday, false));
