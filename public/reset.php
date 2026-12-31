<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$raw = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$token = find_valid_token($raw, 'reset');
$error = '';

if ($token && is_post()) {
    csrf_check();
    $pass = (string)($_POST['password'] ?? '');
    $conf = (string)($_POST['password_confirm'] ?? '');
    $st = db()->prepare('SELECT email, name FROM users WHERE id = ?');
    $st->execute([(int)$token['user_id']]);
    $tokenUser = $st->fetch() ?: [];
    if ($p = password_problem($pass, (string)($tokenUser['email'] ?? ''), (string)($tokenUser['name'] ?? ''))) {
        $error = $p;
    } elseif ($pass !== $conf) {
        $error = 'Les mots de passe ne correspondent pas.';
    } else {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($pass, PASSWORD_DEFAULT), $token['user_id']]);
        consume_token((int)$token['id']);
        logout_everywhere((int)$token['user_id']);
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([(int)$token['user_id']]);
        clear_attempts((string)$st->fetchColumn());
        // Ouvrir le lien prouve l'accès à la boîte mail : on peut valider l'adresse
        db()->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
            ->execute([$token['user_id']]);
        $st = db()->prepare('SELECT email FROM users WHERE id = ?');
        $st->execute([$token['user_id']]);
        clear_attempts((string)$st->fetchColumn());
        logout_user();
        flash('success', 'Mot de passe modifié. Vous pouvez vous connecter.');
        redirect('login');
    }
}

render_header('Nouveau mot de passe');
?>
<div class="auth-card">
  <h1>Nouveau mot de passe</h1>
<?php if (!$token): ?>
  <div class="flash flash-error">Ce lien est invalide ou a expiré.</div>
  <p><a class="btn btn-block" href="<?= url('forgot') ?>">Demander un nouveau lien</a></p>
<?php else: ?>
  <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($raw) ?>">
    <label>Nouveau mot de passe
      <input type="password" name="password" required minlength="8" autofocus autocomplete="new-password">
    </label>
    <label>Confirmer
      <input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password">
    </label>
    <button type="submit" class="btn btn-primary btn-block">Enregistrer</button>
  </form>
<?php endif; ?>
</div>
<?php render_footer();
