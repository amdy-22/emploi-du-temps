<?php
declare(strict_types=1);

/**
 * Import d'un emploi du temps depuis un fichier CSV ou Excel (.xlsx).
 * Colonnes reconnues (l'ordre importe peu, les accents et majuscules non plus) :
 *   Titre*, Date*, Début*, Fin*, Date de fin, Lieu, Catégorie, Jours, Une semaine sur, Jusqu'au, Notes, Rappel
 */

const IMPORT_COLUMNS = [
    'title'          => ['titre', 'title', 'intitule', 'cours', 'matiere', 'evenement'],
    'start_date'     => ['date', 'date_debut', 'jour_debut', 'debut_date', 'start_date'],
    'start_time'     => ['debut', 'heure_debut', 'heure_de_debut', 'start', 'start_time', 'de'],
    'end_time'       => ['fin', 'heure_fin', 'heure_de_fin', 'end', 'end_time', 'a'],
    'end_date'       => ['date_fin', 'date_de_fin', 'end_date'],
    'location'       => ['lieu', 'salle', 'location', 'adresse'],
    'category'       => ['categorie', 'category', 'type'],
    'weekdays'       => ['jours', 'repetition', 'repeter', 'jours_de_repetition', 'weekdays'],
    'week_interval'  => ['une_semaine_sur', 'frequence', 'toutes_les_n_semaines', 'interval'],
    'repeat_until'   => ['jusqu_au', 'jusqu_a', 'fin_repetition', 'until', 'repeat_until'],
    'notes'          => ['notes', 'note', 'remarques', 'commentaire', 'description', 'professeur', 'enseignant'],
    'reminder'       => ['rappel', 'rappel_min', 'reminder'],
];

/** Lit le fichier et renvoie un tableau de lignes (tableaux de chaînes). */
function import_read_file(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') return import_read_xlsx($path);
    if (in_array($ext, ['csv', 'txt'], true)) return import_read_csv($path);
    throw new RuntimeException('Format non pris en charge. Utilisez un fichier .csv ou .xlsx (Excel).');
}

function import_read_csv(string $path): array
{
    $raw = (string)file_get_contents($path);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);           // BOM UTF-8
    if (!mb_check_encoding($raw, 'UTF-8')) {                      // CSV Excel "ANSI"
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }
    $first = strtok($raw, "\n") ?: '';
    $delim = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
    if (substr_count($first, "\t") > substr_count($first, $delim)) $delim = "\t";

    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $raw);
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
        if ($r === [null]) continue;
        $rows[] = array_map(fn($v) => trim((string)$v), $r);
    }
    fclose($fh);
    return $rows;
}

const XLSX_MAX_PART_BYTES = 20 * 1024 * 1024;  // taille décompressée max d'une partie du fichier
const XLSX_MAX_COLUMNS = 50;                    // colonnes lues (le modèle en utilise une dizaine)
const XLSX_MAX_ROWS = 2000;                     // lignes lues avant de renoncer

/**
 * Lit une partie du .xlsx en vérifiant d'abord sa taille décompressée : un petit fichier
 * piégé (« bombe zip ») ne peut pas remplir la mémoire du serveur.
 */
function xlsx_part(ZipArchive $zip, string $name): string|false
{
    $st = $zip->statName($name);
    if ($st === false) return false;
    if ($st['size'] > XLSX_MAX_PART_BYTES) {
        throw new RuntimeException('Fichier Excel trop volumineux une fois décompressé. Enregistrez-le en CSV ou découpez-le.');
    }
    return $zip->getFromName($name);
}

/** Lecteur .xlsx minimal (première feuille) sans dépendance. */
function import_read_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException("L'extension PHP zip n'est pas disponible : enregistrez votre fichier en CSV.");
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Fichier Excel illisible.');

    $shared = [];
    if (($xml = xlsx_part($zip, 'xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        foreach ($sx->si as $si) {
            if (isset($si->t)) {
                $shared[] = (string)$si->t;
            } else {
                $s = '';
                foreach ($si->r as $run) $s .= (string)$run->t;
                $shared[] = $s;
            }
        }
    }

    // Première feuille : via workbook + relations, sinon sheet1.xml
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wb = xlsx_part($zip, 'xl/workbook.xml');
    $rels = xlsx_part($zip, 'xl/_rels/workbook.xml.rels');
    if ($wb && $rels) {
        $wbx = simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
        $relx = simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
        $sheet = $wbx->sheets->sheet[0] ?? null;
        if ($sheet) {
            $rid = (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($relx->Relationship as $rel) {
                if ((string)$rel['Id'] === $rid) {
                    $target = ltrim((string)$rel['Target'], '/');
                    $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }
    }
    try {
        $xml = xlsx_part($zip, $sheetPath);
    } finally {
        $zip->close();
    }
    if ($xml === false) throw new RuntimeException('Feuille Excel introuvable.');

    $sx = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    $rows = [];
    foreach ($sx->sheetData->row as $row) {
        if (count($rows) >= XLSX_MAX_ROWS) {
            throw new RuntimeException('Trop de lignes dans ce fichier (500 maximum par import).');
        }
        $line = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $col = 0;
            foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) $col = $col * 26 + (ord($ch) - 64);
            if ($col < 1 || $col > XLSX_MAX_COLUMNS) continue;   // colonnes lointaines ignorées
            $type = (string)$c['t'];
            $v = match ($type) {
                's' => $shared[(int)$c->v] ?? '',
                'inlineStr' => (string)$c->is->t,
                'b' => (string)$c->v === '1' ? 'VRAI' : 'FAUX',
                default => (string)$c->v,
            };
            $line[$col - 1] = trim($v);
        }
        if ($line) {
            $max = max(array_keys($line));
            $rows[] = array_map(fn($i) => $line[$i] ?? '', range(0, $max));
        }
    }
    return $rows;
}

/** Associe chaque colonne du fichier à un champ connu. */
function import_map_header(array $header): array
{
    $map = [];
    foreach ($header as $i => $label) {
        $n = normalize_label((string)$label);
        $n = trim($n, '_');
        foreach (IMPORT_COLUMNS as $field => $aliases) {
            if (!isset($map[$field]) && in_array($n, $aliases, true)) {
                $map[$field] = $i;
                break;
            }
        }
    }
    return $map;
}

function import_date(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return null;
    if (is_numeric($v) && (float)$v > 20000) {                     // numéro de série Excel
        return (new DateTimeImmutable('1899-12-30'))->modify('+' . (int)$v . ' days')->format('Y-m-d');
    }
    foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!d/m/y'] as $f) {
        $d = DateTimeImmutable::createFromFormat($f, $v);
        $err = DateTimeImmutable::getLastErrors();
        $clean = $err === false || ($err['warning_count'] === 0 && $err['error_count'] === 0);
        if ($d && $clean && (int)$d->format('Y') >= 1970) return $d->format('Y-m-d');
    }
    return null;
}

function import_time(string $v): ?string
{
    $v = strtolower(str_replace(' ', '', trim($v)));
    if ($v === '') return null;
    if (is_numeric($v) && (float)$v < 1) {                         // fraction de journée Excel
        $m = (int)round((float)$v * 1440);
        return $m >= 1440 ? '23:59' : minutes_to_hm($m);
    }
    if (preg_match('/^(\d{1,2})(?:[h:](\d{2})?)?(?::\d{2})?$/', $v, $m)) {
        $h = (int)$m[1];
        $min = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
        if ($h <= 23 && $min <= 59) return sprintf('%02d:%02d', $h, $min);
    }
    return null;
}

/** "Lun, Mer", "lundi mercredi", "1,3", "L Me" -> [1, 3] */
function import_weekdays(string $v): array
{
    $v = normalize_label($v);
    if ($v === '' || $v === '_') return [];
    $names = ['lundi' => 1, 'lun' => 1, 'mardi' => 2, 'mar' => 2, 'mercredi' => 3, 'mer' => 3, 'jeudi' => 4, 'jeu' => 4,
              'vendredi' => 5, 'ven' => 5, 'samedi' => 6, 'sam' => 6, 'dimanche' => 7, 'dim' => 7];
    $out = [];
    foreach (array_filter(explode('_', $v)) as $tok) {
        if (ctype_digit($tok) && (int)$tok >= 1 && (int)$tok <= 7) $out[] = (int)$tok;
        elseif (isset($names[$tok])) $out[] = $names[$tok];
        else return [-1];                                          // valeur inconnue -> erreur
    }
    return array_values(array_unique($out));
}

/**
 * Analyse les lignes : renvoie [lignes valides prêtes à enregistrer, erreurs par ligne, colonnes trouvées].
 */
function import_analyse(int $uid, array $rows): array
{
    if (count($rows) < 2) throw new RuntimeException('Le fichier est vide ou ne contient que la ligne d\'en-tête.');
    if (count($rows) > 501) throw new RuntimeException('500 lignes maximum par import.');
    $map = import_map_header($rows[0]);
    foreach (['title', 'start_date', 'start_time', 'end_time'] as $req) {
        if (!isset($map[$req])) {
            throw new RuntimeException('Colonnes obligatoires : Titre, Date, Début, Fin. Téléchargez le modèle pour voir le format attendu.');
        }
    }
    $existing = [];
    foreach (get_categories($uid) as $c) $existing[mb_strtolower($c['name'])] = (int)$c['id'];

    $valid = [];
    $errors = [];
    foreach (array_slice($rows, 1) as $i => $r) {
        $line = $i + 2;
        $get = fn($f) => isset($map[$f]) ? (string)($r[$map[$f]] ?? '') : '';
        if (implode('', $r) === '') continue;

        $rowErrors = [];
        $date = import_date($get('start_date'));
        if (!$date) $rowErrors[] = 'date « ' . $get('start_date') . ' » non reconnue';
        $start = import_time($get('start_time'));
        if (!$start) $rowErrors[] = 'heure de début « ' . $get('start_time') . ' » non reconnue';
        $end = import_time($get('end_time'));
        if (!$end) $rowErrors[] = 'heure de fin « ' . $get('end_time') . ' » non reconnue';
        $endDate = $get('end_date') !== '' ? import_date($get('end_date')) : null;
        if ($get('end_date') !== '' && !$endDate) $rowErrors[] = 'date de fin non reconnue';
        // Fin avant début sans date de fin : on suppose que le créneau passe minuit
        if ($date && $start && $end && !$endDate && minutes($end) <= minutes($start)) {
            $endDate = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
        }
        $days = import_weekdays($get('weekdays'));
        if ($days === [-1]) $rowErrors[] = 'jours « ' . $get('weekdays') . ' » non reconnus (ex. : Lun, Mer)';
        $until = $get('repeat_until') !== '' ? import_date($get('repeat_until')) : null;
        if ($get('repeat_until') !== '' && !$until) $rowErrors[] = 'date « jusqu\'au » non reconnue';
        $reminder = $get('reminder') !== '' ? (int)$get('reminder') : '';

        if ($rowErrors) {
            $errors[$line] = implode(', ', $rowErrors);
            continue;
        }

        $catName = trim($get('category'));
        $in = [
            'title' => $get('title'), 'location' => $get('location'), 'notes' => $get('notes'),
            'start_date' => $date, 'start_time' => $start, 'end_date' => $endDate ?? $date, 'end_time' => $end,
            'category_id' => $existing[mb_strtolower($catName)] ?? '',
            'weekly' => $days ? 1 : 0, 'weekdays' => $days,
            'week_interval' => $get('week_interval') !== '' ? (int)$get('week_interval') : 1,
            'repeat_until' => $until ?? '', 'reminder_minutes' => $reminder,
        ];
        [$data, $err] = validate_event($uid, $in);
        if ($err) {
            $errors[$line] = implode(' ', $err);
            continue;
        }
        $data['_category_name'] = $catName;
        $data['_line'] = $line;
        $valid[] = $data;
    }
    return [$valid, $errors, array_keys($map)];
}

/** Enregistre les lignes validées (crée les catégories manquantes). */
function import_commit(int $uid, array $valid): int
{
    quota_check($uid, 'events', count($valid));   // tout ou rien, avant d'écrire
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($valid as $data) {
            if (!$data['category_id'] && $data['_category_name'] !== '') {
                $data['category_id'] = find_or_create_category($uid, $data['_category_name']);
            }
            save_event($uid, $data);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return count($valid);
}
