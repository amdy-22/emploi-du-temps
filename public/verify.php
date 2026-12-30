<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

// Renvoi de l'email de confirmation
if (is_post()) {
    csrf_check();
    $uid = (int)($_SESSION['pending_verify'] ?? 0);
    if ($uid) {
        $st = db()->prepare('SELECT id, name, email FROM users WHERE id = ? AND email_verified_at IS NULL');
        $st->execute([$uid]);
        if (($u = $st->fetch()) && mail_throttle_ok('verify', $u['email'])) {
            send_verification_email($u);
            flash('success', 'Un nouvel email de confirmation a été envoyé à ' . $u['email'] . '.');
        } elseif ($u) {
            flash('info', 'Un email vient déjà d\'être envoyé. Patientez quelques minutes avant d\'en demander un nouveau.');
        }
    }
    redirect('login');
}

// Clic sur le lien reçu par email
$token = find_valid_token((string)($_GET['token'] ?? ''), 'verify');
if (!$token) {
    flash('error', 'Ce lien de confirmation est invalide ou a expiré. Connectez-vous pour en recevoir un nouveau.');
    redirect('login');
}
consume_token((int)$token['id']);
db()->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL')
    ->execute([$token['user_id']]);
unset($_SESSION['pending_verify']);

$st = db()->prepare('SELECT email, disabled_at FROM users WHERE id = ?');
$st->execute([$token['user_id']]);
$u = $st->fetch();
if (!$u || $u['disabled_at']) {
    flash('error', 'Ce compte a été désactivé.');
    redirect('login');
}
// On ne connecte pas automatiquement : l'utilisateur se connecte avec son mot de passe
flash('success', 'Adresse email confirmée. Vous pouvez maintenant vous connecter.');
redirect('login?email=' . urlencode($u['email']));
