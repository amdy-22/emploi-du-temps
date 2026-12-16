<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('week.php');

$open = $GLOBALS['config']['app']['registration_open'] ?? true;
$errors = [];
$name = $email = '';

if ($open && is_post()) {
    csrf_check();
    $name = input('name');
    $email = mb_strtolower(input('email'));
    $pass = $_POST['password'] ?? '';
    $pass2 = $_POST['password_confirm'] ?? '';

    if ($name === '' || mb_strlen($name) > 100) $errors['name'] = 'Indiquez votre nom (100 caractères max).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) $errors['email'] = 'Adresse email invalide.';
    if (!is_string($pass) || strlen($pass) < 8) $errors['password'] = 'Le mot de passe doit contenir au moins 8 caractères.';
    elseif ($pass !== $pass2) $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';

    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetchColumn()) {
            $errors['email'] = 'Un compte existe déjà avec cette adresse.';
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $st = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $st->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        $uid = (int)$pdo->lastInsertId();
        create_default_categories($uid);
        $pdo->commit();

        login_user($uid);
        flash('success', 'Bienvenue ' . $name . ' ! Ajoutez votre premier créneau.');
        redirect('week.php');
    }
}

render_header('Créer un compte');
?>
<div class="auth-card">
  <h1><?= e(app_name()) ?></h1>
  <p class="muted">Créez votre compte et organisez votre semaine.</p>
<?php if (!$open): ?>
  <div class="flash flash-info">Les inscriptions sont fermées pour le moment.</div>
<?php else: ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <label>Nom
      <input type="text" name="name" value="<?= e($name) ?>" required maxlength="100" autocomplete="name">
    </label>
    <?= field_error($errors, 'name') ?>
    <label>Email
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
    </label>
    <?= field_error($errors, 'email') ?>
    <label>Mot de passe
      <input type="password" name="password" required minlength="8" autocomplete="new-password">
    </label>
    <?= field_error($errors, 'password') ?>
    <label>Confirmer le mot de passe
      <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
    </label>
    <?= field_error($errors, 'password_confirm') ?>
    <button type="submit" class="btn btn-primary btn-block">Créer mon compte</button>
  </form>
<?php endif; ?>
  <p class="auth-switch">Déjà inscrit ? <a href="login.php">Se connecter</a></p>
</div>
<?php render_footer();
