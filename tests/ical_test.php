<?php
// Export iCalendar (.ics, RFC 5545)

test('caractères spéciaux échappés', function () {
    eq('Cours\, TP\; salle B2\nétage 1', ical_text("Cours, TP; salle B2\nétage 1"));
    eq('C:\\\\dossier', ical_text('C:\\dossier'));
});

test('lignes repliées à 75 octets sans couper un caractère accentué', function () {
    $folded = ical_fold('SUMMARY:' . str_repeat('é', 60));
    foreach (explode("\r\n", $folded) as $line) {
        ok(strlen($line) <= 75, 'ligne trop longue : ' . strlen($line));
        ok(mb_check_encoding($line, 'UTF-8'), 'caractère coupé en deux');
    }
    eq('SUMMARY:' . str_repeat('é', 60), str_replace("\r\n ", '', $folded), 'le texte déplié est intact');
});

test('heures converties en UTC', function () {
    eq('20261217T070000Z', ical_utc(new DateTimeImmutable('2026-12-17 08:00')));   // Porto-Novo = UTC+1
});

test('calendrier complet et valide', function () {
    $occ = expand_rows([[
        'id' => 7, 'title' => 'Cours 5G', 'location' => 'Salle B2', 'notes' => null, 'category_name' => 'Cours',
        'category_color' => '#4f46e5', 'start_date' => '2026-12-17', 'start_time' => '08:00', 'end_time' => '10:00',
        'end_offset_days' => 0, 'recurrence' => 'none', 'weekdays' => null, 'week_interval' => 1, 'repeat_until' => null,
    ]], '2026-12-14', '2026-12-20');
    $ics = build_ical($occ, 'Test');
    ok(str_starts_with($ics, "BEGIN:VCALENDAR\r\n"), 'en-tête');
    ok(str_ends_with($ics, "END:VCALENDAR\r\n"), 'fin');
    ok(str_contains($ics, "UID:7-2026-12-17@exemple.test\r\n"), 'identifiant unique');
    ok(str_contains($ics, "DTSTART:20261217T070000Z\r\nDTEND:20261217T090000Z\r\n"), 'horaires');
    ok(str_contains($ics, "LOCATION:Salle B2\r\n"), 'lieu');
    eq(1, substr_count($ics, 'BEGIN:VEVENT'));
});
