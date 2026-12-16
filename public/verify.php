<?php
require __DIR__ . '/../app/bootstrap.php';

// Renvoi de l'email de confirmation
if (is_post()) {
    csrf_check();
    $uid = (int)($_SESSION['pending_verify'] ?? 0);
    if ($uid) {
        $st = db()->prepare('SELECT id, name, email FROM users WHERE id = ? AND email_verified_at IS NULL');
        $st->execute([$uid]);
        if (($u = $st->fetch()) && mail_rate_ok('verify')) {
            send_verification_email($u);
            flash('success', 'Un nouvel email de confirmation a été envoyé à ' . $u['email'] . '.');
        } elseif ($u) {
            flash('info', 'Patientez une minute avant de demander un nouvel email.');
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

$st = db()->prepare('SELECT disabled_at FROM users WHERE id = ?');
$st->execute([$token['user_id']]);
if ($st->fetchColumn()) {
    flash('error', 'Ce compte a été désactivé.');
    redirect('login');
}
login_user((int)$token['user_id']);
flash('success', 'Adresse email confirmée. Bienvenue ! Ajoutez votre premier créneau.');
redirect('week');
