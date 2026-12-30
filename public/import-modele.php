<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_login();

$monday = monday_of(new DateTimeImmutable('today'))->modify('+7 days');
$d = fn(int $n) => $monday->modify("+$n days")->format('d/m/Y');
$rows = [
    ['Titre', 'Date', 'Début', 'Fin', 'Date de fin', 'Jours', 'Une semaine sur', "Jusqu'au", 'Catégorie', 'Lieu', 'Notes', 'Rappel'],
    ['Cours de 5G Core', $d(0), '08:00', '10:00', '', 'Lun, Mer', '1', '30/06/2027', 'Cours', 'Salle B2', 'M. Houngbo', '15'],
    ['TP Réseaux (semaine A)', $d(1), '14:00', '17:00', '', 'Mar', '2', '', 'Cours', 'Labo 1', '', ''],
    ['TP Réseaux (semaine B)', $d(8), '14:00', '17:00', '', 'Mar', '2', '', 'Cours', 'Labo 2', '', ''],
    ['Garde de nuit', $d(4), '22:00', '06:00', $d(5), '', '', '', 'Travail', 'Siège', '', '60'],
    ['Révision Security+', $d(3), '19:00', '20:30', '', '', '', '', 'Révisions', '', 'Chapitre 4', ''],
];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="modele-emploi-du-temps.csv"');
echo "\xEF\xBB\xBF"; // BOM pour qu'Excel lise bien les accents
$out = fopen('php://output', 'w');
foreach ($rows as $r) fputcsv($out, $r, ';', '"', '');
fclose($out);
