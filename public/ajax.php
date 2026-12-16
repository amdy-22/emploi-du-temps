<?php
// Point d'entrée AJAX de l'interface (session + jeton CSRF dans l'en-tête X-CSRF-Token)
require __DIR__ . '/../app/bootstrap.php';

$user = current_user();
if (!$user) json_response(['ok' => false, 'error' => 'Session expirée, reconnectez-vous.'], 401);
if (!is_post() || !csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Requête invalide. Rechargez la page.'], 403);
}
$uid = (int)$user['id'];
$in = json_decode((string)file_get_contents('php://input'), true) ?: [];

switch ($_GET['action'] ?? '') {
    case 'move':
        $ev = find_event($uid, (int)($in['id'] ?? 0));
        if (!$ev) json_response(['ok' => false, 'error' => 'Créneau introuvable.'], 404);
        $res = move_event(
            $uid, $ev,
            (string)($in['occ'] ?? ''),
            ($in['scope'] ?? '') === 'series' ? 'series' : 'occurrence',
            (string)($in['date'] ?? ''),
            (int)($in['start'] ?? -1),
            (int)($in['end'] ?? -1)
        );
        if ($res['ok']) {
            flash($res['conflicts'] ? 'warn' : 'success', $res['conflicts']
                ? 'Créneau déplacé. Attention : il chevauche ' . $res['conflicts'] . ' autre(s) créneau(x).'
                : 'Créneau déplacé.');
        }
        json_response($res, $res['ok'] ? 200 : 422);

    default:
        json_response(['ok' => false, 'error' => 'Action inconnue.'], 404);
}
