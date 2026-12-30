<?php
declare(strict_types=1);
/**
 * API JSON v1. Authentification : en-tête "Authorization: Bearer edt_xxx" (clé créée dans Compte).
 *
 *   GET    /api/v1                       documentation courte
 *   (sans réécriture d'URL : /api.php/v1/...)
 *   GET    /api/v1/me
 *   GET    /api/v1/categories
 *   GET    /api/v1/events?from=AAAA-MM-JJ&to=AAAA-MM-JJ   occurrences (92 jours max)
 *   GET    /api/v1/events/{id}           créneau (ou série) brut
 *   POST   /api/v1/events                créer
 *   PUT    /api/v1/events/{id}           remplacer
 *   DELETE /api/v1/events/{id}
 *   GET    /api/v1/tasks?status=open|done|all
 *   POST   /api/v1/tasks                 {"title", "due_date"?, "event_id"?, "occ_date"?}
 *   PATCH  /api/v1/tasks/{id}            {"done": true|false}
 *   DELETE /api/v1/tasks/{id}
 */
define('NO_SESSION', true);
require __DIR__ . '/../app/bootstrap.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') { http_response_code(204); exit; }

$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
// "/api/v1/events/12" (avec réécriture) ou "/api.php/v1/events/12" (sans)
$route = preg_match('#/api(?:\.php)?(/.*)?$#', $path, $m) ? trim($m[1] ?? '', '/') : '';
$parts = $route === '' ? [] : explode('/', $route);

if (($parts[0] ?? '') !== 'v1') api_error(404, 'Version d\'API inconnue. Utilisez /api/v1.');
$resource = $parts[1] ?? '';
$rid = isset($parts[2]) ? (int)$parts[2] : null;

if ($resource === '') {
    json_response(['name' => app_name() . ' API', 'version' => 1, 'auth' => 'Authorization: Bearer <clé>',
        'endpoints' => ['GET /me', 'GET /categories', 'GET /events?from&to', 'GET|PUT|DELETE /events/{id}', 'POST /events',
                        'GET /tasks?status', 'POST /tasks', 'PATCH|DELETE /tasks/{id}']]);
}

// Authentification
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($auth === '' && function_exists('getallheaders')) {
    // Certains Apache (sans la règle du .htaccess) ne transmettent pas cet en-tête dans $_SERVER
    foreach (getallheaders() as $name => $value) {
        if (strcasecmp($name, 'Authorization') === 0) $auth = $value;
    }
}
$key = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
$user = user_from_api_token($key);
if (!$user) api_error(401, 'Clé API manquante ou invalide.');
$uid = (int)$user['id'];

// Limite de débit : N requêtes par minute et par clé (config api.rate_per_minute, 120 par défaut)
$rateLimit = max(1, (int)config('api.rate_per_minute', 120));
db()->prepare("INSERT INTO api_rate (token_id, window_start, hits) VALUES (?, DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:00'), 1)
               ON DUPLICATE KEY UPDATE hits = hits + 1")->execute([$user['token_id']]);
$st = db()->prepare("SELECT hits FROM api_rate WHERE token_id = ? AND window_start = DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:00')");
$st->execute([$user['token_id']]);
$hits = (int)$st->fetchColumn();
header('X-RateLimit-Limit: ' . $rateLimit);
header('X-RateLimit-Remaining: ' . max(0, $rateLimit - $hits));
if (random_int(1, 100) === 1) db()->exec('DELETE FROM api_rate WHERE window_start < NOW() - INTERVAL 1 HOUR');
if ($hits > $rateLimit) {
    header('Retry-After: ' . (60 - (int)date('s')));
    api_error(429, 'Trop de requêtes : ' . $rateLimit . ' par minute maximum. Réessayez dans un instant.');
}

$body = [];
if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) api_error(400, 'Corps JSON invalide.');
}

function api_error(int $status, string $msg, array $extra = []): never
{
    json_response(['error' => $msg] + $extra, $status);
}

/** Convertit le JSON de l'API vers le format attendu par validate_event(). */
function api_event_input(array $b): array
{
    $r = $b['recurrence'] ?? null;
    return [
        'title' => $b['title'] ?? '', 'location' => $b['location'] ?? '', 'notes' => $b['notes'] ?? '',
        'start_date' => $b['start_date'] ?? '', 'start_time' => $b['start_time'] ?? '',
        'end_date' => $b['end_date'] ?? '', 'end_time' => $b['end_time'] ?? '',
        'category_id' => $b['category_id'] ?? '', 'reminder_minutes' => $b['reminder_minutes'] ?? '',
        'weekly' => is_array($r) ? 1 : 0,
        'weekdays' => is_array($r) ? ($r['weekdays'] ?? []) : [],
        'week_interval' => is_array($r) ? ($r['interval'] ?? 1) : 1,
        'repeat_until' => is_array($r) ? ($r['until'] ?? '') : '',
    ];
}

function api_event(array $e): array
{
    return [
        'id' => (int)$e['id'], 'title' => $e['title'], 'location' => $e['location'], 'notes' => $e['notes'],
        'category_id' => $e['category_id'] !== null ? (int)$e['category_id'] : null,
        'start_date' => $e['start_date'], 'start_time' => hm($e['start_time']),
        'end_date' => (new DateTimeImmutable($e['start_date']))->modify('+' . (int)$e['end_offset_days'] . ' days')->format('Y-m-d'),
        'end_time' => hm($e['end_time']),
        'recurrence' => $e['recurrence'] === 'weekly' ? [
            'weekdays' => array_map('intval', explode(',', (string)$e['weekdays'])),
            'interval' => (int)$e['week_interval'], 'until' => $e['repeat_until'],
        ] : null,
        'reminder_minutes' => $e['reminder_minutes'] !== null ? (int)$e['reminder_minutes'] : null,
        'parent_id' => $e['parent_id'] !== null ? (int)$e['parent_id'] : null,
        'original_date' => $e['original_date'],
    ];
}

function api_task(array $t): array
{
    return ['id' => (int)$t['id'], 'title' => $t['title'], 'due_date' => $t['due_date'],
            'event_id' => $t['event_id'] !== null ? (int)$t['event_id'] : null, 'occ_date' => $t['occ_date'],
            'done' => $t['done_at'] !== null, 'done_at' => $t['done_at'], 'created_at' => $t['created_at']];
}

switch ("$method $resource" . ($rid !== null ? ' id' : '')) {
    case 'GET me':
        json_response(['id' => $uid, 'name' => $user['name'], 'email' => $user['email']]);

    case 'GET categories':
        json_response(['data' => array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name'], 'color' => $c['color']], get_categories($uid))]);

    case 'GET events':
        $from = parse_date($_GET['from'] ?? null) ?? monday_of(new DateTimeImmutable('today'));
        $to = parse_date($_GET['to'] ?? null) ?? $from->modify('+6 days');
        if ($to < $from || days_between($from->format('Y-m-d'), $to->format('Y-m-d')) > 92) {
            api_error(422, 'Période invalide (92 jours maximum).');
        }
        $data = array_map(fn($o) => [
            'event_id' => (int)$o['id'], 'occurrence_date' => $o['occ_date'], 'title' => $o['title'],
            'start' => $o['start_dt']->format(DATE_ATOM), 'end' => $o['end_dt']->format(DATE_ATOM),
            'location' => $o['location'], 'category' => $o['category_name'], 'color' => $o['color'],
            'recurring' => $o['recurrence'] === 'weekly',
        ], occurrences_between($uid, $from, $to));
        json_response(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'data' => $data]);

    case 'GET events id':
        $e = find_event($uid, $rid) ?? api_error(404, 'Créneau introuvable.');
        json_response(['data' => api_event($e)]);

    case 'POST events':
    case 'PUT events id':
        if ($rid !== null && !find_event($uid, $rid)) api_error(404, 'Créneau introuvable.');
        [$data, $errors] = validate_event($uid, api_event_input($body));
        if ($errors) api_error(422, 'Données invalides.', ['fields' => $errors]);
        $id = save_event($uid, $data, $rid);
        json_response(['data' => api_event(find_event($uid, $id)),
                       'conflicts' => count(find_conflicts($uid, $data, $id))], $rid ? 200 : 201);

    case 'DELETE events id':
        delete_event($uid, $rid) || api_error(404, 'Créneau introuvable.');
        json_response(['deleted' => true]);

    case 'GET tasks':
        $status = $_GET['status'] ?? 'open';
        $cond = $status === 'done' ? 'done_at IS NOT NULL' : ($status === 'all' ? '1' : 'done_at IS NULL');
        $st = db()->prepare("SELECT * FROM tasks WHERE user_id = ? AND $cond ORDER BY due_date IS NULL, due_date, id LIMIT 500");
        $st->execute([$uid]);
        json_response(['data' => array_map('api_task', $st->fetchAll())]);

    case 'POST tasks':
        $err = create_task($uid, (string)($body['title'] ?? ''), $body['due_date'] ?? null,
            isset($body['event_id']) ? (int)$body['event_id'] : null,
            parse_date($body['occ_date'] ?? null)?->format('Y-m-d'));
        if ($err) api_error(422, $err);
        json_response(['data' => api_task(find_task($uid, (int)db()->lastInsertId()))], 201);

    case 'PATCH tasks id':
        $t = find_task($uid, $rid) ?? api_error(404, 'Tâche introuvable.');
        if (array_key_exists('done', $body) && (bool)$body['done'] !== ($t['done_at'] !== null)) toggle_task($uid, $rid);
        json_response(['data' => api_task(find_task($uid, $rid))]);

    case 'DELETE tasks id':
        delete_task($uid, $rid) || api_error(404, 'Tâche introuvable.');
        json_response(['deleted' => true]);

    default:
        api_error(404, 'Route inconnue.');
}
