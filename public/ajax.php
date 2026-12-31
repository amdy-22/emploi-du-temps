<?php
declare(strict_types=1);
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

    case 'push_subscribe':
        if (!push_configured()) json_response(['ok' => false, 'error' => "Les notifications ne sont pas configurées sur ce serveur."], 503);
        $endpoint = (string)($in['endpoint'] ?? '');
        $p256dh = (string)($in['keys']['p256dh'] ?? '');
        $auth = (string)($in['keys']['auth'] ?? '');
        if (!push_endpoint_valid($endpoint)
            || strlen(b64url_decode($p256dh)) !== 65 || strlen(b64url_decode($auth)) !== 16) {
            json_response(['ok' => false, 'error' => 'Abonnement invalide.'], 422);
        }
        // Un appareil = un abonnement ; s'il appartenait à un autre compte (appareil partagé), il change de propriétaire
        db()->prepare('INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
                       VALUES (?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth),
                                               user_agent = VALUES(user_agent)')
            ->execute([$uid, $endpoint, hash('sha256', $endpoint), $p256dh, $auth,
                       mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
        // Au plus PUSH_MAX_DEVICES appareils : les plus anciens laissent la place
        $st = db()->prepare('SELECT id FROM push_subscriptions WHERE user_id = ? ORDER BY COALESCE(last_used_at, created_at) DESC, id DESC');
        $st->execute([$uid]);
        $old = array_slice($st->fetchAll(PDO::FETCH_COLUMN), PUSH_MAX_DEVICES);
        if ($old) {
            db()->prepare('DELETE FROM push_subscriptions WHERE user_id = ? AND id IN (' . implode(',', array_map('intval', $old)) . ')')
                ->execute([$uid]);
        }
        json_response(['ok' => true]);

    case 'push_unsubscribe':
        db()->prepare('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?')
            ->execute([$uid, hash('sha256', (string)($in['endpoint'] ?? ''))]);
        json_response(['ok' => true]);

    case 'push_test':
        if (time() - ($_SESSION['push_test_at'] ?? 0) < 10) {
            json_response(['ok' => false, 'error' => 'Patientez quelques secondes avant un nouvel essai.'], 429);
        }
        $_SESSION['push_test_at'] = time();
        $n = push_to_user($uid, [
            'title' => 'Notifications activées',
            'body'  => 'Vous recevrez ici les rappels de vos créneaux.',
            'url'   => app_url('week'),
            'tag'   => 'test',
        ]);
        json_response($n ? ['ok' => true, 'sent' => $n]
            : ['ok' => false, 'error' => "Aucun appareil n'a pu être joint. Désactivez puis réactivez les notifications."], $n ? 200 : 502);

    default:
        json_response(['ok' => false, 'error' => 'Action inconnue.'], 404);
}
