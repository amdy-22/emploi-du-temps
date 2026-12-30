<?php
declare(strict_types=1);
// Export iCalendar (.ics) :
//  - ics?date=AAAA-MM-JJ : semaine affichée (utilisateur connecté)
//  - ics?feed=JETON      : lien d'abonnement pour Google Agenda / Outlook / iPhone (sans connexion)
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/ical.php';

if (isset($_GET['feed'])) {
    $token = (string)$_GET['feed'];
    $user = null;
    if (preg_match('/^[a-f0-9]{64}$/', $token)) {
        $st = db()->prepare('SELECT id, name, email FROM users WHERE ical_token_hash = ? AND disabled_at IS NULL');
        $st->execute([hash('sha256', $token)]);
        $user = $st->fetch() ?: null;
        if ($user && !email_allowed($user['email'])) $user = null;
    }
    if (!$user) {
        http_response_code(404);
        exit('Lien d\'abonnement invalide ou désactivé.');
    }
    // Un mois en arrière, six mois en avant
    $today = new DateTimeImmutable('today');
    $occs = occurrences_between((int)$user['id'], $today->modify('-30 days'), $today->modify('+180 days'));
    header('Content-Type: text/calendar; charset=utf-8');
    header('Cache-Control: private, max-age=900');
    echo build_ical($occs, app_name() . ' · ' . $user['name']);
    exit;
}

$user = require_login();
$ref = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$monday = monday_of($ref);
$sunday = $monday->modify('+6 days');
$occs = occurrences_between((int)$user['id'], $monday, $sunday);

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="emploi-du-temps-' . $monday->format('Y-m-d') . '.ics"');
echo build_ical($occs, app_name() . ' · semaine du ' . date_fr($monday, false));
