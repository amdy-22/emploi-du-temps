<?php
declare(strict_types=1);

const JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
const JOURS_COURTS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'];
const MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const REMINDER_CHOICES = [5 => '5 min avant', 10 => '10 min avant', 15 => '15 min avant', 30 => '30 min avant',
                          60 => '1 h avant', 120 => '2 h avant', 1440 => 'La veille (24 h avant)'];

function config(string $path, mixed $default = null): mixed
{
    $v = $GLOBALS['config'];
    foreach (explode('.', $path) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_name(): string
{
    return (string)config('app.name', 'Mon Emploi du Temps');
}

/**
 * Les adresses sans .php ("/week") ne marchent que si la réécriture d'URL est active
 * (.htaccess sous Apache, router.php avec "php -S"). Ces deux mécanismes posent CLEAN_URLS ;
 * sinon on génère automatiquement des liens en .php, et le site fonctionne quand même.
 */
function clean_urls(): bool
{
    return !empty($_SERVER['CLEAN_URLS']) || !empty($_SERVER['REDIRECT_CLEAN_URLS'])
        || !empty($_SERVER['REDIRECT_REDIRECT_CLEAN_URLS']);
}

/** Lien vers une page : url('week') -> "week" ou "week.php" ; garde ?requête et #ancre. */
function url(string $page): string
{
    if (clean_urls() || !preg_match('/^([a-z][a-z-]*)([?#].*)?$/', $page, $m)) return $page;
    return $m[1] . '.php' . ($m[2] ?? '');
}

/** URL absolue d'une page (pour les emails et le cron). */
function app_url(string $path = ''): string
{
    $path = url($path);
    $base = rtrim((string)config('app.url', ''), '/');
    if ($base === '' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = request_is_https() ? 'https' : 'http';
        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir;
    }
    return $base . '/' . ltrim($path, '/');
}

/** Adresse d'un fichier statique avec sa date de modification : le navigateur recharge le fichier dès qu'il change. */
function asset(string $path): string
{
    $file = dirname(__DIR__) . '/public/' . $path;
    return $path . '?v=' . (is_file($file) ? filemtime($file) : '0');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Chemin du dossier public vu par le navigateur, ex. "/" ou "/emploi-du-temps/public/". */
function base_path(): string
{
    return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
}

function redirect(string $url): never
{
    $url = url($url);
    // Une page interne ("week.php?date=...") devient un chemin absolu ("/week.php?date=..."),
    // sinon le navigateur la résoudrait par rapport à l'adresse courante (ex. /a/b/week.php).
    if (preg_match('/^[a-z][a-z-]*(\.php)?([?#].*)?$/', $url)) {
        $url = base_path() . $url;
    }
    header('Location: ' . $url);
    exit;
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $t): bool
{
    return is_string($t) && $t !== '' && hash_equals(csrf_token(), $t);
}

function csrf_check(): void
{
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Session expirée ou requête invalide. Rechargez la page et réessayez.');
    }
}

/* ---------- Messages flash ---------- */

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Dates ---------- */

function parse_date(mixed $s): ?DateTimeImmutable
{
    if (!is_string($s) || $s === '') return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $d : null;
}

function parse_time(mixed $s): ?string
{
    if (!is_string($s) || $s === '') return null;
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d\d)?$/', $s, $m)) {
        return $m[1] . ':' . $m[2];
    }
    return null;
}

function minutes(string $time): int
{
    [$h, $m] = array_map('intval', explode(':', $time));
    return $h * 60 + $m;
}

function hm(string $time): string
{
    return substr($time, 0, 5);
}

function minutes_to_hm(int $m): string
{
    $m = max(0, min(1439, $m));
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

function monday_of(DateTimeImmutable $d): DateTimeImmutable
{
    return $d->setTime(0, 0)->modify('-' . ((int)$d->format('N') - 1) . ' days');
}

function days_between(string $a, string $b): int
{
    return (int)(new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a');
}

function date_fr(DateTimeImmutable $d, bool $withDay = true): string
{
    $s = (int)$d->format('j') . ' ' . MOIS[(int)$d->format('n')] . ' ' . $d->format('Y');
    return $withDay ? JOURS[(int)$d->format('N')] . ' ' . $s : $s;
}

function date_short(DateTimeImmutable $d): string
{
    return JOURS_COURTS[(int)$d->format('N')] . ' ' . (int)$d->format('j') . ' ' . MOIS[(int)$d->format('n')];
}

function fmt_duration(int $m): string
{
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $h . 'h' . ($r ? str_pad((string)$r, 2, '0', STR_PAD_LEFT) : '');
}

/* ---------- Divers ---------- */

function valid_color(string $c): bool
{
    return (bool)preg_match('/^#[0-9a-fA-F]{6}$/', $c);
}

/** Couleur de texte lisible (noir ou blanc) selon la couleur de fond. */
/** Luminance relative d'une couleur #rrggbb (définition WCAG 2). */
function relative_luminance(string $hex): float
{
    if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) $hex = '#64748b';
    $c = array_map(function (int $i) use ($hex): float {
        $v = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
        return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }, [0, 1, 2]);
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

/** Rapport de contraste WCAG entre deux couleurs (de 1 à 21 ; 4,5 minimum pour du texte). */
function contrast_ratio(string $a, string $b): float
{
    [$hi, $lo] = [max(relative_luminance($a), relative_luminance($b)), min(relative_luminance($a), relative_luminance($b))];
    return ($hi + 0.05) / ($lo + 0.05);
}

/** Couleur du texte posé sur un fond : blanc ou presque noir, celle qui contraste le plus. */
function text_on(string $hex): string
{
    return contrast_ratio($hex, '#ffffff') >= contrast_ratio($hex, '#111827') ? '#ffffff' : '#111827';
}

/**
 * Journal applicatif (table app_log), lisible dans l'administration : échecs d'envoi d'emails,
 * de notifications... Ne fait jamais échouer la page qui l'appelle.
 */
function app_log(string $source, string $message, string $level = 'error'): void
{
    error_log("[$source] $message");
    try {
        db()->prepare('INSERT INTO app_log (level, source, message) VALUES (?, ?, ?)')
            ->execute([$level, mb_substr($source, 0, 30), mb_substr($message, 0, 500)]);
    } catch (Throwable) {
        // table absente (migration non faite) ou base indisponible : le journal PHP suffit
    }
}

/**
 * La requête arrive-t-elle par un proxy de confiance (celui de l'hébergeur) ?
 * AlwaysData, comme beaucoup d'hébergeurs, reçoit le HTTPS sur son proxy et transmet la requête
 * au serveur web en HTTP, avec l'IP du visiteur dans X-Real-IP / X-Forwarded-For et le protocole
 * dans X-Forwarded-Proto (en-têtes qu'il retire s'ils viennent du visiteur).
 * Réglage app.trust_proxy :
 *   'auto' (défaut) : proxy reconnu quand la connexion vient d'une adresse privée ou locale
 *   true / false   : toujours / jamais
 *   ['10.0.0.1', ...] : uniquement depuis ces adresses
 */
function from_trusted_proxy(): bool
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($remote === '') return false;
    $mode = config('app.trust_proxy', 'auto');
    if (is_array($mode)) return in_array($remote, $mode, true);
    if ($mode === true) return true;
    if ($mode !== 'auto') return false;
    // Adresse privée (10/8, 172.16/12, 192.168/16, fc00::/7) ou réservée (127/8, ::1...) : pas Internet
    return filter_var($remote, FILTER_VALIDATE_IP) !== false
        && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/** Le visiteur est-il en HTTPS (directement, ou jusqu'au proxy de l'hébergeur) ? */
function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    return from_trusted_proxy() && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Adresse IP du visiteur (celle que transmet le proxy de confiance, sinon celle de la connexion). */
function client_ip(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (from_trusted_proxy()) {
        $candidates = [(string)($_SERVER['HTTP_X_REAL_IP'] ?? '')];
        // X-Forwarded-For : « client, proxy1, proxy2 » ; la dernière adresse publique est celle vue par le proxy
        $chain = array_reverse(array_map('trim', explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));
        foreach ($chain as $ip) $candidates[] = $ip;
        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) return substr($ip, 0, 45);
        }
    }
    return substr($remote, 0, 45);
}

/** Minuscules sans accents, pour comparer des libellés ("Catégorie" == "categorie"). */
function normalize_label(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', '’' => "'"]);
    return preg_replace('/[^a-z0-9]+/', '_', $s) ?? $s;
}

function random_token(): string
{
    return bin2hex(random_bytes(32));
}
