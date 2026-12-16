<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

function verify_current_password(int $uid, string $pass): bool
{
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$uid]);
    return password_verify($pass, (string)$st->fetchColumn());
}

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name = input('name');
        $sh = (int)($_POST['week_start_hour'] ?? 7);
        $eh = (int)($_POST['week_end_hour'] ?? 21);
        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'Nom invalide.');
        } elseif ($sh < 0 || $sh > 23 || $eh < 1 || $eh > 24 || $eh <= $sh) {
            flash('error', "La plage horaire est invalide (l'heure de fin doit être après l'heure de début).");
        } else {
            db()->prepare('UPDATE users SET name = ?, week_start_hour = ?, week_end_hour = ? WHERE id = ?')
                ->execute([$name, $sh, $eh, $uid]);
            flash('success', 'Profil mis à jour.');
        }
        redirect('account.php');
    }

    if ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $conf = (string)($_POST['new_password_confirm'] ?? '');
        if (!verify_current_password($uid, $cur)) {
            flash('error', 'Mot de passe actuel incorrect.');
        } elseif (strlen($new) < 8) {
            flash('error', 'Le nouveau mot de passe doit contenir au moins 8 caractères.');
        } elseif ($new !== $conf) {
            flash('error', 'Les nouveaux mots de passe ne correspondent pas.');
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash('success', 'Mot de passe modifié.');
        }
        redirect('account.php');
    }

    if ($action === 'delete') {
        if (!verify_current_password($uid, (string)($_POST['confirm_password'] ?? ''))) {
            flash('error', 'Mot de passe incorrect, le compte n\'a pas été supprimé.');
            redirect('account.php');
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        logout_user();
        flash('info', 'Votre compte et toutes vos données ont été supprimés.');
        redirect('login.php');
    }
}

render_header('Compte', $user);
?>
<div class="page-head">
  <h1>Mon compte</h1>
  <p class="muted"><?= e($user['email']) ?></p>
</div>

<form method="post" class="card form-grid">
  <?= csrf_field() ?>
  <h2 class="span-2">Profil et affichage</h2>
  <label class="span-2">Nom
    <input type="text" name="name" value="<?= e($user['name']) ?>" maxlength="100" required>
  </label>
  <label>Journée affichée à partir de
    <select name="week_start_hour">
      <?php for ($h = 0; $h <= 23; $h++): ?>
        <option value="<?= $h ?>" <?= (int)$user['week_start_hour'] === $h ? 'selected' : '' ?>><?= $h ?>h</option>
      <?php endfor; ?>
    </select>
  </label>
  <label>Jusqu'à
    <select name="week_end_hour">
      <?php for ($h = 1; $h <= 24; $h++): ?>
        <option value="<?= $h ?>" <?= (int)$user['week_end_hour'] === $h ? 'selected' : '' ?>><?= $h ?>h</option>
      <?php endfor; ?>
    </select>
  </label>
  <div class="span-2 actions">
    <button type="submit" name="action" value="profile" class="btn btn-primary">Enregistrer</button>
  </div>
</form>

<form method="post" class="card form-grid">
  <?= csrf_field() ?>
  <h2 class="span-2">Changer de mot de passe</h2>
  <label class="span-2">Mot de passe actuel
    <input type="password" name="current_password" required autocomplete="current-password">
  </label>
  <label>Nouveau mot de passe
    <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
  </label>
  <label>Confirmer
    <input type="password" name="new_password_confirm" required minlength="8" autocomplete="new-password">
  </label>
  <div class="span-2 actions">
    <button type="submit" name="action" value="password" class="btn btn-primary">Modifier</button>
  </div>
</form>

<form method="post" class="card danger-zone form-grid" data-confirm="Supprimer définitivement votre compte et tout votre emploi du temps ?">
  <?= csrf_field() ?>
  <h2 class="span-2">Supprimer mon compte</h2>
  <p class="span-2 muted">Tous vos créneaux et catégories seront effacés. Cette action est irréversible.</p>
  <label class="span-2">Mot de passe
    <input type="password" name="confirm_password" required autocomplete="current-password">
  </label>
  <div class="span-2 actions">
    <button type="submit" name="action" value="delete" class="btn btn-danger">Supprimer mon compte</button>
  </div>
</form>
<?php render_footer();
