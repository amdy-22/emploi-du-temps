<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('week');

$done = false;
$email = '';
if (is_post()) {
    csrf_check();
    $start = microtime(true);
    $email = mb_strtolower(input('email'));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) && mail_throttle_ok('reset', $email)) {
        $st = db()->prepare('SELECT id, name, email FROM users WHERE email = ? AND disabled_at IS NULL');
        $st->execute([$email]);
        if ($u = $st->fetch()) {
            send_reset_email($u);
        }
    }
    // Même message et même durée dans tous les cas : on ne révèle pas si l'adresse a un compte.
    respond_no_faster_than($start);
    $done = true;
}

render_header('Mot de passe oublié');
?>
<div class="auth-card">
  <h1>Mot de passe oublié</h1>
<?php if ($done): ?>
  <div class="flash flash-success">Si un compte existe pour <strong><?= e($email) ?></strong>, un email avec un lien de réinitialisation vient d'être envoyé. Le lien est valable <?= RESET_TOKEN_MINUTES ?> minutes.</div>
<?php else: ?>
  <p class="muted">Indiquez votre adresse email, nous vous enverrons un lien pour choisir un nouveau mot de passe.</p>
  <form method="post">
    <?= csrf_field() ?>
    <label>Email
      <input type="email" name="email" required autofocus autocomplete="email">
    </label>
    <button type="submit" class="btn btn-primary btn-block">Envoyer le lien</button>
  </form>
<?php endif; ?>
  <p class="auth-switch"><a href="<?= url('login') ?>">Retour à la connexion</a></p>
</div>
<?php render_footer();
