<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('week.php');

$error = '';
$email = '';

if (is_post()) {
    csrf_check();
    $email = mb_strtolower(input('email'));
    $pass = $_POST['password'] ?? '';

    if (too_many_attempts($email)) {
        $error = 'Trop de tentatives. Réessayez dans ' . LOGIN_WINDOW_MIN . ' minutes.';
    } else {
        $st = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();

        if ($u && is_string($pass) && password_verify($pass, $u['password_hash'])) {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            clear_attempts($email);
            login_user((int)$u['id']);
            redirect('week.php');
        }
        record_failed_attempt($email);
        $error = 'Email ou mot de passe incorrect.';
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
  <form method="post">
    <?= csrf_field() ?>
    <label>Email
      <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="email">
    </label>
    <label>Mot de passe
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
  </form>
  <p class="auth-switch">Pas encore de compte ? <a href="register.php">Créer un compte</a></p>
</div>
<?php render_footer();
