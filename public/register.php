<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('week');

$open = (bool)config('app.registration_open', true);
$errors = [];
$name = $email = '';
$sent = false;

if ($open && is_post()) {
    csrf_check();
    $start = microtime(true);
    $name = input('name');
    $email = mb_strtolower(input('email'));
    $pass = $_POST['password'] ?? '';
    $pass2 = $_POST['password_confirm'] ?? '';

    if ($name === '' || mb_strlen($name) > 100) $errors['name'] = 'Indiquez votre nom (100 caractères max).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) $errors['email'] = 'Adresse email invalide.';
    if ($p = password_problem($pass, $email, $name)) $errors['password'] = $p;
    elseif ($pass !== $pass2) $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';

    if (!$errors && !email_allowed($email)) {
        $errors['email'] = "Ce service est en phase de test : l'inscription est réservée à quelques utilisateurs.";
    }

    // 5 inscriptions par heure et par IP (comptes existants compris : la réponse ne les distingue pas)
    if (!$errors && !ip_rate_ok('register', 5, 3600)) {
        $errors['email'] = "Trop d'inscriptions depuis votre connexion. Réessayez dans une heure.";
    }

    $existing = null;
    if (!$errors) {
        $st = db()->prepare('SELECT id, name, email, email_verified_at FROM users WHERE email = ?');
        $st->execute([$email]);
        $existing = $st->fetch() ?: null;
        if ($existing && !verification_required()) {
            // Sans confirmation par email, impossible de rester neutre : on le dit
            $errors['email'] = 'Un compte existe déjà avec cette adresse.';
        }
    }

    if (!$errors && $existing) {
        // Adresse déjà inscrite : même écran que pour une nouvelle inscription, et c'est le titulaire
        // qui est prévenu par email (confirmation renvoyée, ou « vous avez déjà un compte »)
        password_hash($pass, PASSWORD_DEFAULT);   // même calcul, même durée
        if (mail_throttle_ok('verify', $email)) {
            $existing['email_verified_at'] ? send_account_exists_email($existing) : send_verification_email($existing);
        }
        $_SESSION['pending_verify'] = (int)$existing['id'];
        respond_no_faster_than($start);
        $sent = true;
    } elseif (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO users (name, email, password_hash, email_verified_at) VALUES (?, ?, ?, ?)')
            ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), verification_required() ? null : date('Y-m-d H:i:s')]);
        $uid = (int)$pdo->lastInsertId();
        create_default_categories($uid);
        $pdo->commit();

        if (verification_required()) {
            // Compté dans la limite d'envoi : au-delà (trop d'inscriptions depuis cette IP), pas d'email ;
            // l'utilisateur en redemandera un depuis la page de connexion.
            if (mail_throttle_ok('verify', $email)) {
                send_verification_email(['id' => $uid, 'name' => $name, 'email' => $email]);
            }
            $_SESSION['pending_verify'] = $uid;
            respond_no_faster_than($start);
            $sent = true;
        } else {
            login_user($uid);
            flash('success', 'Bienvenue ' . $name . ' ! Ajoutez votre premier créneau.');
            redirect('week');
        }
    }
}

render_header('Créer un compte');
?>
<div class="auth-card">
  <h1><?= e(app_name()) ?></h1>
<?php if ($sent): ?>
  <div class="flash flash-success">Presque fini ! Un email vient d'être envoyé à <strong><?= e($email) ?></strong>.</div>
  <p>Ouvrez-le pour activer votre compte. Pensez à regarder dans les courriers indésirables.</p>
  <form method="post" action="<?= url('verify') ?>">
    <?= csrf_field() ?>
    <button type="submit" name="action" value="resend" class="btn btn-block">Renvoyer l'email</button>
  </form>
<?php elseif (!$open): ?>
  <div class="flash flash-info">Les inscriptions sont fermées pour le moment.</div>
<?php else: ?>
  <p class="muted">Créez votre compte et organisez votre semaine.</p>
  <?php if (access_restricted()): ?>
    <div class="flash flash-info">Phase de test : l'inscription est réservée aux testeurs invités.</div>
  <?php endif; ?>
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
      <input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">
    </label>
    <?= field_error($errors, 'password') ?>
    <label>Confirmer le mot de passe
      <input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password">
    </label>
    <?= field_error($errors, 'password_confirm') ?>
    <button type="submit" class="btn btn-primary btn-block">Créer mon compte</button>
  </form>
<?php endif; ?>
  <p class="auth-switch">Déjà inscrit ? <a href="<?= url('login') ?>">Se connecter</a></p>
  <p class="auth-switch small"><a href="<?= url('donnees') ?>">Ce que l'application fait de vos données</a></p>
</div>
<?php render_footer();
