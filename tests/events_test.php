<?php
// Moteur des créneaux : répétitions, semaines A/B, créneaux de nuit, chevauchements

/** Un créneau minimal (id 0 : aucune lecture en base). */
function ev(array $o): array
{
    return $o + [
        'id' => 0, 'title' => 'Test', 'location' => null, 'notes' => null, 'category_name' => null, 'category_color' => null,
        'start_time' => '08:00', 'end_time' => '10:00', 'end_offset_days' => 0,
        'recurrence' => 'none', 'weekdays' => null, 'week_interval' => 1, 'repeat_until' => null,
    ];
}

test('créneau ponctuel : une seule occurrence', function () {
    $occ = expand_rows([ev(['start_date' => '2026-12-15'])], '2026-12-14', '2026-12-20');
    eq(1, count($occ));
    eq('2026-12-15 08:00', $occ[0]['start_dt']->format('Y-m-d H:i'));
    eq(120, $occ[0]['minutes']);
});

test('série lundi et mercredi : 2 occurrences par semaine', function () {
    $occ = expand_rows([ev(['start_date' => '2026-12-14', 'recurrence' => 'weekly', 'weekdays' => '1,3'])], '2026-12-14', '2026-12-27');
    eq(['2026-12-14', '2026-12-16', '2026-12-21', '2026-12-23'], array_column($occ, 'occ_date'));
});

test('une semaine sur deux (semaines A/B)', function () {
    $occ = expand_rows([ev(['start_date' => '2026-12-17', 'recurrence' => 'weekly', 'weekdays' => '4', 'week_interval' => 2])],
        '2026-12-14', '2027-01-10');
    eq(['2026-12-17', '2026-12-31'], array_column($occ, 'occ_date'));
});

test('la série s\'arrête à la date de fin', function () {
    $occ = expand_rows([ev(['start_date' => '2026-12-14', 'recurrence' => 'weekly', 'weekdays' => '1', 'repeat_until' => '2026-12-21'])],
        '2026-12-14', '2027-01-31');
    eq(['2026-12-14', '2026-12-21'], array_column($occ, 'occ_date'));
});

test('un créneau de nuit 22h-6h dure 8 h et touche deux jours', function () {
    $mon = new DateTimeImmutable('2026-12-14');
    $occ = expand_rows([ev(['start_date' => '2026-12-18', 'start_time' => '22:00', 'end_time' => '06:00', 'end_offset_days' => 1])],
        '2026-12-14', '2026-12-20');
    eq(480, $occ[0]['minutes']);
    $days = occurrences_by_day($occ, $mon, $mon->modify('+6 days'));
    eq([1320, 1440], [$days['2026-12-18'][0]['seg_start'], $days['2026-12-18'][0]['seg_end']]);
    eq([0, 360], [$days['2026-12-19'][0]['seg_start'], $days['2026-12-19'][0]['seg_end']]);
    ok($days['2026-12-19'][0]['cont_before'], 'le 2e jour est marqué comme suite');
});

test('un créneau de nuit commencé la veille apparaît dans la semaine', function () {
    $occ = expand_rows([ev(['start_date' => '2026-12-13', 'start_time' => '22:00', 'end_time' => '06:00', 'end_offset_days' => 1])],
        '2026-12-14', '2026-12-20');
    eq(1, count($occ), 'dimanche 22h -> lundi 6h');
});

test('les créneaux qui se chevauchent sont placés côte à côte', function () {
    $segs = [
        ['seg_start' => 480, 'seg_end' => 600],   // 8h-10h
        ['seg_start' => 540, 'seg_end' => 660],   // 9h-11h : chevauche le 1er
        ['seg_start' => 720, 'seg_end' => 780],   // 12h-13h : seul
    ];
    $l = layout_day($segs);
    eq([0, 1, 0], array_column($l, 'lane'));
    eq([2, 2, 1], array_column($l, 'lanes'));
});

test('un créneau qui commence à la fin d\'un autre ne le chevauche pas', function () {
    $l = layout_day([['seg_start' => 480, 'seg_end' => 600], ['seg_start' => 600, 'seg_end' => 660]]);
    eq([1, 1], array_column($l, 'lanes'));
});

test('libellé de répétition', function () {
    eq('Une semaine sur deux : Mar, Jeu', recurrence_label(ev(['recurrence' => 'weekly', 'weekdays' => '2,4', 'week_interval' => 2])));
});

test('collapse_lanes : au-delà de 3 colonnes, un badge « +N »', function () {
    $seg = fn(int $a, int $b) => ['seg_start' => $a, 'seg_end' => $b];
    // 5 créneaux qui se chevauchent tous entre 9h et 10h, puis un seul à 14h
    $day = layout_day([$seg(540, 600), $seg(540, 600), $seg(545, 600), $seg(550, 610), $seg(555, 620), $seg(840, 900)]);
    eq(5, $day[0]['lanes']);
    [$shown, $badges] = collapse_lanes($day, 3);
    eq(3, count($shown), '2 créneaux du groupe + celui de 14h');
    eq(1, count($badges));
    eq(3, $badges[0]['count']);
    eq(2, $badges[0]['lane']);
    eq(550 > 0 && $badges[0]['seg_start'] === 545, true, 'le badge commence au premier créneau masqué');
    eq(620, $badges[0]['seg_end']);
    foreach ($shown as $s) eq(true, $s['lanes'] <= 3);
});

test('collapse_lanes : rien ne change jusqu\'à 3 colonnes', function () {
    $day = layout_day([['seg_start' => 540, 'seg_end' => 600], ['seg_start' => 540, 'seg_end' => 600], ['seg_start' => 550, 'seg_end' => 600]]);
    [$shown, $badges] = collapse_lanes($day, 3);
    eq(3, count($shown));
    eq([], $badges);
});
