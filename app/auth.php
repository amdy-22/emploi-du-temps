<?php
declare(strict_types=1);

const MAX_LOGIN_ATTEMPTS = 5;      // par email + IP
const LOGIN_WINDOW_MIN   = 15;     // fenêtre en minutes
const ACCOUNT_MAX_FAILS  = 30;     // échecs par compte et par heure, toutes IP confondues
// Empreinte bcrypt d'un mot de passe aléatoire : vérifiée quand le compte n'existe pas,
// pour que la réponse prenne le même temps (on ne révèle pas quelles adresses ont un compte)
const DUMMY_PASSWORD_HASH = '$2y$10$XHr9wGHYJXXEKH6lBFKP1.6gSCCBYc3y7P8E.DZWPs9adsNlelWVu';
const VERIFY_TOKEN_HOURS = 48;
const RESET_TOKEN_MINUTES = 60;

/* ---------- Utilisateur courant ---------- */

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $st = db()->prepare('SELECT id, name, email, week_start_hour, week_end_hour, email_verified_at, is_admin, disabled_at, session_version
                                   FROM users WHERE id = ?');
            $st->execute([$_SESSION['user_id']]);
            $user = $st->fetch() ?: null;
            // Compte désactivé, retiré de la liste des testeurs, ou mot de passe changé
            // depuis un autre appareil (version de session dépassée) : on déconnecte
            if (!$user || $user['disabled_at'] || !email_allowed($user['email'])
                || (int)($_SESSION['sv'] ?? 0) !== (int)$user['session_version']) {
                $user = null;
                unset($_SESSION['user_id']);
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('info', 'Connectez-vous pour accéder à votre emploi du temps.');
        redirect('login');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if (empty($u['is_admin'])) {
        http_response_code(403);
        exit('Accès réservé aux administrateurs.');
    }
    return $u;
}

function login_user(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    $st = db()->prepare('SELECT session_version FROM users WHERE id = ?');
    $st->execute([$id]);
    $_SESSION['sv'] = (int)$st->fetchColumn();
    unset($_SESSION['csrf']);
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$id]);
    // IP connue du compte : elle reste autorisée même si le compte subit une attaque
    db()->prepare('INSERT INTO login_known_ips (user_id, ip_hash) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE last_at = NOW()')->execute([$id, known_ip_hash()]);
}

/**
 * Déconnecte toutes les sessions ouvertes du compte (autres navigateurs, téléphones...).
 * Avec $keepCurrent, la session en cours reste connectée.
 */
function logout_everywhere(int $uid, bool $keepCurrent = false): void
{
    db()->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$uid]);
    if ($keepCurrent) {
        $st = db()->prepare('SELECT session_version FROM users WHERE id = ?');
        $st->execute([$uid]);
        session_regenerate_id(true);
        $_SESSION['sv'] = (int)$st->fetchColumn();
    }
}

function logout_user(): void
{
    // On vide la session et on change d'identifiant (l'ancienne session est détruite).
    // La session reste ouverte pour pouvoir afficher un message flash ensuite.
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Liste des testeurs autorisés (config app.allowed_emails). Liste vide = tout le monde. */
function email_allowed(string $email): bool
{
    $list = array_map(fn($e) => mb_strtolower(trim((string)$e)), (array)config('app.allowed_emails', []));
    $list = array_filter($list);
    return !$list || in_array(mb_strtolower(trim($email)), $list, true);
}

function access_restricted(): bool
{
    return (bool)array_filter((array)config('app.allowed_emails', []));
}

function verification_required(): bool
{
    return (bool)config('app.require_email_verification', true);
}

/* ---------- Mots de passe ---------- */

const PASSWORD_MIN = 8;
const PASSWORD_MAX_BYTES = 72;   // bcrypt ignore tout ce qui dépasse 72 octets

// Mots de passe parmi les plus utilisés (listes publiques de fuites) : essayés en premier par les attaquants
const COMMON_PASSWORDS = [
    'password',
    'password1',
    'password123',
    'passw0rd',
    'motdepasse',
    'motdepasse1',
    'motdepasse123',
    '12345678',
    '123456789',
    '1234567890',
    '12345678910',
    '0123456789',
    '87654321',
    '11111111',
    '00000000',
    '12341234',
    '11223344',
    '123123123',
    '1234qwer',
    'qwertyui',
    'qwerty123',
    'qwertyuiop',
    'azertyui',
    'azerty123',
    'azertyuiop',
    'azerty12',
    'abcd1234',
    'abc12345',
    'abcdefgh',
    'iloveyou',
    'iloveyou1',
    'jetaime',
    'jetaime1',
    'jetaime123',
    'soleil123',
    'doudou123',
    'bonjour123',
    'bonjour1',
    'loulou123',
    'marseille',
    'paris123',
    'benin123',
    'cotonou123',
    'football',
    'football1',
    'baseball',
    'dragon123',
    'sunshine',
    'princess',
    'welcome1',
    'welcome123',
    'admin123',
    'administrator',
    'letmein1',
    'trustno1',
    'monkey123',
    'master123',
    'superman',
    'batman123',
    'starwars',
    'computer',
    'internet',
    'samsung1',
    'google123',
    'facebook',
    'whatever',
    'qazwsxedc',
    '1q2w3e4r',
    '1qaz2wsx',
    'zaq12wsx',
    'changeme',
    'secret12',
    'secret123456',
    'azerty1234',
];

/**
 * Message d'erreur si le mot de passe ne convient pas, null sinon.
 * $email et $name : le mot de passe ne doit pas les reprendre.
 */
function password_problem(mixed $pass, string $email = '', string $name = ''): ?string
{
    if (!is_string($pass) || mb_strlen($pass) < PASSWORD_MIN) {
        return 'Le mot de passe doit contenir au moins ' . PASSWORD_MIN . ' caractères.';
    }
    if (strlen($pass) > PASSWORD_MAX_BYTES) {
        return 'Le mot de passe est trop long (' . PASSWORD_MAX_BYTES . ' caractères maximum, moins avec des accents).';
    }
    $low = mb_strtolower($pass);
    if (in_array($low, COMMON_PASSWORDS, true) || count(array_unique(mb_str_split($low))) < 4) {
        return 'Ce mot de passe est trop courant ou trop simple : il serait deviné en quelques essais.';
    }
    $local = mb_strtolower((string)strstr($email, '@', true));
    $nameLow = mb_strtolower(trim($name));
    if ((mb_strlen($local) >= 4 && str_contains($low, $local)) || (mb_strlen($nameLow) >= 4 && str_contains($low, $nameLow))) {
        return 'Le mot de passe ne doit pas reprendre votre nom ou votre adresse email.';
    }
    return null;
}

/**
 * Limite d'une action par IP (inscriptions...) : au plus $max fois en $seconds secondes.
 * Enregistre l'action si elle est permise. Même table que les limites d'emails (nettoyée chaque jour).
 */
function ip_rate_ok(string $kind, int $max, int $seconds): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM email_throttle WHERE kind = ? AND ip = ? AND sent_at > NOW() - INTERVAL ? SECOND');
    $st->execute([$kind, client_ip(), $seconds]);
    if ((int)$st->fetchColumn() >= $max) return false;
    db()->prepare("INSERT INTO email_throttle (kind, email, ip) VALUES (?, '', ?)")->execute([$kind, client_ip()]);
    return true;
}

/* ---------- Anti force brute ---------- */

function too_many_attempts(string $email): bool
{
    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE)'
    );
    $st->execute([client_ip()]);
    if ((int)$st->fetchColumn() >= MAX_LOGIN_ATTEMPTS * 4) return true;

    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND ip = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE)'
    );
    $st->execute([$email, client_ip()]);
    if ((int)$st->fetchColumn() >= MAX_LOGIN_ATTEMPTS) return true;

    // Force brute répartie sur beaucoup d'IP : au-delà de ACCOUNT_MAX_FAILS échecs en une heure,
    // le compte n'accepte plus que les IP d'où il s'est déjà connecté (le vrai titulaire n'est pas bloqué)
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([$email]);
    if ((int)$st->fetchColumn() < ACCOUNT_MAX_FAILS) return false;
    $st = db()->prepare('SELECT COUNT(*) FROM login_known_ips k JOIN users u ON u.id = k.user_id WHERE u.email = ? AND k.ip_hash = ?');
    $st->execute([$email, known_ip_hash()]);
    return !(int)$st->fetchColumn();
}

/** Empreinte de l'IP du visiteur (on ne garde pas l'adresse elle-même pour les connexions réussies). */
function known_ip_hash(): string
{
    return hash('sha256', 'edt-ip:' . client_ip());
}

function record_failed_attempt(string $email): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$email, client_ip()]);
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    }
}

function clear_attempts(string $email): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
}

/* ---------- Jetons envoyés par email ---------- */

function create_user_token(int $userId, string $type, int $minutes): string
{
    $token = random_token();
    db()->prepare('DELETE FROM user_tokens WHERE user_id = ? AND type = ?')->execute([$userId, $type]);
    db()->prepare('INSERT INTO user_tokens (user_id, type, token_hash, expires_at)
                   VALUES (?, ?, ?, NOW() + INTERVAL ' . (int)$minutes . ' MINUTE)')
        ->execute([$userId, $type, hash('sha256', $token)]);
    return $token;
}

/** Retourne la ligne du jeton s'il est valide (non expiré, non utilisé). */
function find_valid_token(string $token, string $type): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $st = db()->prepare('SELECT * FROM user_tokens
                          WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > NOW()');
    $st->execute([hash('sha256', $token), $type]);
    return $st->fetch() ?: null;
}

function consume_token(int $tokenId): void
{
    db()->prepare('UPDATE user_tokens SET used_at = NOW() WHERE id = ?')->execute([$tokenId]);
}

function send_verification_email(array $user): bool
{
    $token = create_user_token((int)$user['id'], 'verify', VERIFY_TOKEN_HOURS * 60);
    $url = app_url('verify?token=' . $token);
    $html = mail_layout(
        'Confirmez votre adresse email',
        '<p>Bonjour ' . e($user['name']) . ',</p><p>Merci pour votre inscription. Cliquez sur le bouton ci-dessous pour activer votre compte. Le lien est valable ' . VERIFY_TOKEN_HOURS . ' heures.</p>',
        $url, 'Activer mon compte'
    );
    $text = "Bonjour {$user['name']},\n\nActivez votre compte en ouvrant ce lien (valable " . VERIFY_TOKEN_HOURS . " h) :\n$url\n";
    return send_mail($user['email'], $user['name'], 'Activez votre compte ' . app_name(), $html, $text);
}

/** Inscription tentée avec une adresse qui a déjà un compte : on prévient le titulaire. */
function send_account_exists_email(array $user): bool
{
    $url = app_url('forgot');
    $html = mail_layout(
        'Vous avez déjà un compte',
        '<p>Bonjour ' . e($user['name']) . ',</p><p>Quelqu\'un, peut-être vous, a voulu créer un compte ' . e(app_name())
        . ' avec cette adresse. Elle a déjà un compte : connectez-vous, ou choisissez un nouveau mot de passe si vous l\'avez oublié.</p>'
        . '<p>Si vous n\'êtes pas à l\'origine de cette demande, ignorez simplement cet email.</p>',
        $url, 'Choisir un nouveau mot de passe'
    );
    $text = "Bonjour {$user['name']},\n\nQuelqu'un a voulu créer un compte avec cette adresse, qui en a déjà un.\n"
          . "Mot de passe oublié : $url\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez cet email.\n";
    return send_mail($user['email'], $user['name'], 'Vous avez déjà un compte ' . app_name(), $html, $text);
}

/**
 * Attend que la requête ait duré au moins $seconds depuis $start : la réponse prend le même temps
 * qu'un email parte (compte existant) ou non (adresse inconnue).
 */
function respond_no_faster_than(float $start, float $seconds = 1.2): void
{
    $left = $seconds - (microtime(true) - $start);
    if ($left > 0) usleep((int)($left * 1e6));
}

function send_reset_email(array $user): bool
{
    $token = create_user_token((int)$user['id'], 'reset', RESET_TOKEN_MINUTES);
    $url = app_url('reset?token=' . $token);
    $html = mail_layout(
        'Réinitialiser votre mot de passe',
        '<p>Bonjour ' . e($user['name']) . ',</p><p>Une demande de réinitialisation du mot de passe a été faite pour votre compte. Le lien est valable ' . RESET_TOKEN_MINUTES . ' minutes.</p><p>Si vous n\'êtes pas à l\'origine de cette demande, ignorez simplement cet email.</p>',
        $url, 'Choisir un nouveau mot de passe'
    );
    $text = "Bonjour {$user['name']},\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable " . RESET_TOKEN_MINUTES . " min) :\n$url\n\nSi vous n'avez rien demandé, ignorez cet email.\n";
    return send_mail($user['email'], $user['name'], 'Réinitialisation de votre mot de passe', $html, $text);
}

const MAIL_PER_ADDRESS_IP_HOUR = 5;   // emails d'un même type vers une adresse, depuis une même IP, par heure
const MAIL_PER_ADDRESS_HOUR    = 10;  // même type, même adresse, toutes IP confondues (protège la boîte mail)
const MAIL_PER_IP_HOUR         = 20;  // tous emails confondus depuis une même IP, par heure

/**
 * Limite d'envoi des emails, enregistrée en base (et non dans la session, qu'il suffit
 * de ne pas renvoyer pour la contourner) : 1 par minute et MAIL_PER_ADDRESS_HOUR par heure
 * vers une même adresse, MAIL_PER_IP_HOUR par heure depuis une même IP.
 * Retourne true et enregistre l'envoi s'il est autorisé.
 */
function mail_throttle_ok(string $kind, string $email): bool
{
    $email = mb_strtolower(trim($email));
    $st = db()->prepare('SELECT
            SUM(sent_at > NOW() - INTERVAL 1 MINUTE), COUNT(*), SUM(ip = ?)
          FROM email_throttle WHERE kind = ? AND email = ? AND sent_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([client_ip(), $kind, $email]);
    [$lastMinute, $lastHour, $fromThisIp] = array_map('intval', $st->fetch(PDO::FETCH_NUM));
    // Un tiers ne peut pas épuiser à lui seul la limite d'une adresse : il est arrêté à 5 par heure,
    // et chaque email envoyé arrive de toute façon au titulaire, qui peut en utiliser le lien
    if ($lastMinute > 0 || $fromThisIp >= MAIL_PER_ADDRESS_IP_HOUR || $lastHour >= MAIL_PER_ADDRESS_HOUR) return false;

    $st = db()->prepare('SELECT COUNT(*) FROM email_throttle WHERE ip = ? AND sent_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([client_ip()]);
    if ((int)$st->fetchColumn() >= MAIL_PER_IP_HOUR) return false;

    db()->prepare('INSERT INTO email_throttle (kind, email, ip) VALUES (?, ?, ?)')->execute([$kind, $email, client_ip()]);
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM email_throttle WHERE sent_at < NOW() - INTERVAL 1 DAY');
    }
    return true;
}

/* ---------- API ---------- */

function create_api_token(int $uid, string $name): string
{
    $token = 'edt_' . bin2hex(random_bytes(20));
    db()->prepare('INSERT INTO api_tokens (user_id, name, token_hash) VALUES (?, ?, ?)')
        ->execute([$uid, mb_substr($name, 0, 60), hash('sha256', $token)]);
    return $token;
}

function user_from_api_token(string $token): ?array
{
    if (!preg_match('/^edt_[a-f0-9]{40}$/', $token)) return null;
    $st = db()->prepare('SELECT u.id, u.name, u.email, u.disabled_at, t.id AS token_id
                           FROM api_tokens t JOIN users u ON u.id = t.user_id
                          WHERE t.token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    $u = $st->fetch();
    if (!$u || $u['disabled_at'] || !email_allowed($u['email'])) return null;
    db()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$u['token_id']]);
    return $u;
}

/* ---------- Inscription ---------- */

/** Catégories créées automatiquement à l'inscription. */
function create_default_categories(int $userId): void
{
    $defaults = [
        ['Cours', '#4f46e5'],
        ['Travail', '#0891b2'],
        ['Révisions', '#d97706'],
        ['Sport', '#16a34a'],
        ['Personnel', '#db2777'],
    ];
    $st = db()->prepare('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)');
    foreach ($defaults as [$name, $color]) {
        $st->execute([$userId, $name, $color]);
    }
}
