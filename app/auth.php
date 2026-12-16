<?php
declare(strict_types=1);

const MAX_LOGIN_ATTEMPTS = 5;      // par email + IP
const LOGIN_WINDOW_MIN   = 15;     // fenêtre en minutes

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $st = db()->prepare('SELECT id, name, email, week_start_hour, week_end_hour FROM users WHERE id = ?');
            $st->execute([$_SESSION['user_id']]);
            $user = $st->fetch() ?: null;
            if (!$user) {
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
        redirect('login.php');
    }
    return $u;
}

function login_user(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    unset($_SESSION['csrf']);
}

function logout_user(): void
{
    // On vide la session et on change d'identifiant (l'ancienne session est détruite).
    // La session reste ouverte pour pouvoir afficher un message flash ensuite.
    $_SESSION = [];
    session_regenerate_id(true);
}

function too_many_attempts(string $email): bool
{
    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE (email = ? OR ip = ?) AND attempted_at > (NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE)'
    );
    $st->execute([$email, client_ip()]);
    return (int)$st->fetchColumn() >= MAX_LOGIN_ATTEMPTS * 2
        || count_attempts_for($email) >= MAX_LOGIN_ATTEMPTS;
}

function count_attempts_for(string $email): int
{
    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND ip = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE)'
    );
    $st->execute([$email, client_ip()]);
    return (int)$st->fetchColumn();
}

function record_failed_attempt(string $email): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$email, client_ip()]);
    // Petit nettoyage des vieilles lignes
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    }
}

function clear_attempts(string $email): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, client_ip()]);
}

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
