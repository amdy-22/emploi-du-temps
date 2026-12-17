<?php
// Import CSV / Excel : lecture des valeurs saisies à la main ou venant d'Excel

test('heures : formats courants', function () {
    eq('08:00', import_time('8h'));
    eq('10:30', import_time('10h30'));
    eq('14:05', import_time('14:05'));
    eq('09:00', import_time('9:00:00'));
});

test('heures : fraction de journée Excel', function () {
    eq('12:00', import_time('0.5'));
    eq('09:30', import_time('0.395833333'));
});

test('heures : valeurs invalides refusées', function () {
    eq(null, import_time('25h'));
    eq(null, import_time('midi'));
});

test('dates : formats français, ISO et numéro de série Excel', function () {
    eq('2026-12-15', import_date('15/12/2026'));
    eq('2026-12-15', import_date('2026-12-15'));
    eq('2026-12-15', import_date('15-12-2026'));
    eq('2026-12-15', import_date('46371'));
});

test('dates : date inexistante refusée', function () {
    eq(null, import_date('31/02/2026'));
    eq(null, import_date('demain'));
});

test('jours de répétition : noms, abréviations, chiffres', function () {
    eq([1, 3], import_weekdays('Lun, Mer'));
    eq([1, 4], import_weekdays('lundi jeudi'));
    eq([2, 5], import_weekdays('2,5'));
    eq([], import_weekdays(''));
    eq([-1], import_weekdays('Lun, Funday'), 'valeur inconnue signalée');
});

test('en-têtes reconnus sans accents ni majuscules', function () {
    $map = import_map_header(['TITRE', 'Date', 'Début', 'Fin', 'Salle', "Jusqu'au"]);
    eq(0, $map['title']);
    eq(2, $map['start_time']);
    eq(4, $map['location']);
    eq(5, $map['repeat_until']);
});

test('CSV Excel : séparateur ; et encodage Windows', function () {
    $f = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($f, mb_convert_encoding("Titre;Date;Début;Fin\nRévision;15/12/2026;8h;9h\n", 'Windows-1252', 'UTF-8'));
    $rows = import_read_csv($f);
    unlink($f);
    eq(['Titre', 'Date', 'Début', 'Fin'], $rows[0]);
    eq('Révision', $rows[1][0]);
});

test('CSV : séparateur virgule et BOM UTF-8', function () {
    $f = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($f, "\xEF\xBB\xBFTitre,Date,Début,Fin\n\"Cours, TP\",15/12/2026,08:00,10:00\n");
    $rows = import_read_csv($f);
    unlink($f);
    eq('Titre', $rows[0][0]);
    eq('Cours, TP', $rows[1][0]);
});
