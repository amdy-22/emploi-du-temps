<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('week');

$error = '';
$unverified = false;
// Email pré-rempli après la confirmation de l'adresse (login?email=...)
$email = filter_var((string)($_GET['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '';

if (is_post()) {
    csrf_check();
    $email = mb_strtolower(input('email'));
    $pass = $_POST['password'] ?? '';

    if (too_many_attempts($email)) {
        $error = 'Trop de tentatives. Réessayez dans ' . LOGIN_WINDOW_MIN . ' minutes, ou choisissez un nouveau mot de passe (« Mot de passe oublié »).';
    } else {
        $st = db()->prepare('SELECT id, password_hash, email_verified_at, disabled_at FROM users WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();

        // Toujours un calcul bcrypt, compte existant ou non : même temps de réponse
        $hashOk = password_verify(is_string($pass) ? $pass : '', $u ? $u['password_hash'] : DUMMY_PASSWORD_HASH);
        if ($u && is_string($pass) && $hashOk) {
            clear_attempts($email);
            if (!email_allowed($email)) {
                $error = "Ce service est en phase de test : l'accès est réservé à quelques utilisateurs.";
            } elseif ($u['disabled_at']) {
                $error = 'Ce compte a été désactivé. Contactez l\'administrateur du site.';
            } elseif (!$u['email_verified_at'] && verification_required()) {
                $unverified = true;
                $_SESSION['pending_verify'] = (int)$u['id'];
            } else {
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                        ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
                }
                login_user((int)$u['id']);
                redirect('week');
            }
        } else {
            record_failed_attempt($email);
            $error = 'Email ou mot de passe incorrect.';
        }
    }
}

render_header('Connexion');
?>
<div class="auth-card">
  <h1><?= e(app_name()) ?></h1>
  <p class="muted">Connectez-vous à votre emploi du temps.</p>
<?php if ($error): ?>
  <div class="flash flash-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($unverified): ?>
  <div class="flash flash-info">Votre adresse email n'est pas encore confirmée. Ouvrez le lien reçu par email pour activer votre compte.</div>
  <form method="post" action="<?= url('verify') ?>">
    <?= csrf_field() ?>
    <button type="submit" name="action" value="resend" class="btn btn-block">Renvoyer l'email de confirmation</button>
  </form>
<?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label>Email
      <input type="email" name="email" value="<?= e($email) ?>" required <?= $email === '' ? 'autofocus' : '' ?> autocomplete="email">
    </label>
    <label>Mot de passe
      <input type="password" name="password" required <?= $email !== '' ? 'autofocus' : '' ?> autocomplete="current-password">
    </label>
    <p class="right small"><a href="<?= url('forgot') ?>">Mot de passe oublié ?</a></p>
    <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
  </form>
  <p class="auth-switch">Pas encore de compte ? <a href="<?= url('register') ?>">Créer un compte</a></p>
</div>
<?php render_footer();
