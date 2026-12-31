<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

function verify_current_password(int $uid, string $pass): bool
{
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$uid]);
    return password_verify($pass, (string)$st->fetchColumn());
}

$newToken = null;
$newFeed = null;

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
        redirect('account');
    }

    if ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $conf = (string)($_POST['new_password_confirm'] ?? '');
        if (!verify_current_password($uid, $cur)) {
            flash('error', 'Mot de passe actuel incorrect.');
        } elseif ($p = password_problem($new, $user['email'], $user['name'])) {
            flash('error', $p);
        } elseif ($new !== $conf) {
            flash('error', 'Les nouveaux mots de passe ne correspondent pas.');
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            logout_everywhere($uid, true);
            flash('success', 'Mot de passe modifié. Vos autres appareils ont été déconnectés.');
        }
        redirect('account');
    }

    if ($action === 'logout_others') {
        logout_everywhere($uid, true);
        flash('success', 'Vos autres appareils ont été déconnectés.');
        redirect('account');
    }

    // Créer une clé API ou un lien d'agenda donne un accès durable au compte : mot de passe exigé,
    // pour qu'une session ouverte sur un appareil laissé sans surveillance ne suffise pas
    if (in_array($action, ['api_create', 'ical_create'], true)) {
        $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$uid]);
        if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$st->fetchColumn())) {
            flash('error', $action === 'api_create' ? "Mot de passe incorrect : la clé n'a pas été créée." : "Mot de passe incorrect : le lien n'a pas été créé.");
            redirect('account#' . ($action === 'api_create' ? 'api' : 'ical'));
        }
    }

    if ($action === 'api_create') {
        $name = input('token_name') ?: 'Ma clé';
        $newToken = create_api_token($uid, $name);
        // Affichée une seule fois, sur cette page (pas de redirection)
    }

    if ($action === 'ical_create') {
        $raw = random_token();
        db()->prepare('UPDATE users SET ical_token_hash = ? WHERE id = ?')->execute([hash('sha256', $raw), $uid]);
        $newFeed = app_url('ics?feed=' . $raw);
        // Affiché une seule fois, sur cette page (pas de redirection)
    }

    if ($action === 'ical_disable') {
        db()->prepare('UPDATE users SET ical_token_hash = NULL WHERE id = ?')->execute([$uid]);
        flash('success', "Lien d'abonnement désactivé.");
        redirect('account#ical');
    }

    if ($action === 'api_revoke') {
        db()->prepare('DELETE FROM api_tokens WHERE id = ? AND user_id = ?')->execute([(int)($_POST['token_id'] ?? 0), $uid]);
        flash('success', 'Clé API révoquée.');
        redirect('account#api');
    }

    if ($action === 'delete') {
        if (!verify_current_password($uid, (string)($_POST['confirm_password'] ?? ''))) {
            flash('error', 'Mot de passe incorrect, le compte n\'a pas été supprimé.');
            redirect('account');
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        logout_user();
        header('Clear-Site-Data: "cache"');
        flash('info', 'Votre compte et toutes vos données ont été supprimés.');
        redirect('login');
    }
}

$st = db()->prepare('SELECT ical_token_hash IS NOT NULL FROM users WHERE id = ?');
$st->execute([$uid]);
$hasFeed = (bool)$st->fetchColumn();

$st = db()->prepare('SELECT id, name, last_used_at, created_at FROM api_tokens WHERE user_id = ? ORDER BY id DESC');
$st->execute([$uid]);
$apiTokens = $st->fetchAll();

render_header('Compte', $user, 'account');
?>
<div class="narrow">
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
    <input type="password" name="new_password" required minlength="8" maxlength="72" autocomplete="new-password">
  </label>
  <label>Confirmer
    <input type="password" name="new_password_confirm" required minlength="8" maxlength="72" autocomplete="new-password">
  </label>
  <div class="span-2 actions">
    <button type="submit" name="action" value="password" class="btn btn-primary">Modifier</button>
  </div>
</form>

<form method="post" class="card form-grid" data-confirm="Déconnecter tous vos autres appareils (téléphone, autres navigateurs) ?">
  <?= csrf_field() ?>
  <h2 class="span-2">Appareils connectés</h2>
  <p class="span-2 muted">Vous restez connecté <?= max(1, (int)config('app.session_days', 30)) ?> jours sur chaque appareil sans revenir. Un téléphone perdu, un ordinateur partagé ? Fermez toutes les autres sessions ; celle-ci reste ouverte.</p>
  <div class="span-2 actions">
    <button type="submit" name="action" value="logout_others" class="btn">Se déconnecter partout ailleurs</button>
  </div>
</form>

<section class="card form-wide" id="notifications">
  <h2>Notifications</h2>
  <p class="muted small">Recevez les rappels de vos créneaux en notification sur ce téléphone ou cet ordinateur, même quand l'application est fermée (en plus de l'email). Le rappel se règle sur chaque créneau.</p>
  <?php if (!push_configured()): ?>
    <p class="small"><span class="badge badge-warn">indisponible</span> Les notifications ne sont pas encore configurées sur ce serveur (clés VAPID, voir le README).</p>
  <?php else: ?>
    <div class="push-box" data-push-key="<?= e(push_public_key()) ?>">
      <p class="small push-status" aria-live="polite">Vérification…</p>
      <div class="actions">
        <button type="button" class="btn btn-primary" data-push="on" hidden>Activer sur cet appareil</button>
        <button type="button" class="btn" data-push="test" hidden>Envoyer une notification de test</button>
        <button type="button" class="btn btn-danger" data-push="off" hidden>Désactiver sur cet appareil</button>
      </div>
    </div>
    <?php
      $st = db()->prepare('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?');
      $st->execute([$uid]);
      $nDevices = (int)$st->fetchColumn();
    ?>
    <p class="muted small"><?= $nDevices === 0 ? 'Aucun appareil abonné' : $nDevices . ' appareil' . ($nDevices > 1 ? 's abonnés' : ' abonné') ?> sur ce compte.</p>
  <?php endif; ?>
</section>

<section class="card form-wide" id="ical">
  <h2>Abonnement agenda</h2>
  <p class="muted small">Un lien secret pour afficher votre emploi du temps dans Google Agenda (« Autres agendas » &gt; « À partir de l'URL »), Outlook ou l'agenda de l'iPhone. Il se met à jour tout seul (un mois en arrière, six mois en avant). Le site doit être en ligne : un lien vers localhost ne fonctionne pas.</p>
  <?php if ($newFeed): ?>
    <div class="flash flash-success">
      Lien créé. Copiez-le maintenant, il ne sera plus affiché :
      <code class="token" data-copy><?= e($newFeed) ?></code>
    </div>
  <?php elseif ($hasFeed): ?>
    <p class="small"><span class="badge badge-ok">actif</span> Un lien d'abonnement est en service.</p>
  <?php endif; ?>
  <div class="actions">
    <form method="post" class="inline"<?= $hasFeed || $newFeed ? ' data-confirm="Créer un nouveau lien ? L\'ancien cessera de fonctionner."' : '' ?>>
      <?= csrf_field() ?>
      <input type="password" name="current_password" required autocomplete="current-password" placeholder="Votre mot de passe" aria-label="Votre mot de passe, pour confirmer">
      <button type="submit" name="action" value="ical_create" class="btn"><?= $hasFeed || $newFeed ? 'Générer un nouveau lien' : 'Créer un lien d\'abonnement' ?></button>
    </form>
    <?php if ($hasFeed || $newFeed): ?>
    <form method="post" class="inline" data-confirm="Désactiver le lien ? Les agendas abonnés ne seront plus mis à jour.">
      <?= csrf_field() ?>
      <button type="submit" name="action" value="ical_disable" class="btn btn-danger">Désactiver</button>
    </form>
    <?php endif; ?>
  </div>
</section>

<section class="card form-wide" id="api">
  <h2>Clés API</h2>
  <p class="muted small">Pour connecter une application (mobile, script...) à votre emploi du temps. Envoyez la clé dans l'en-tête <code>Authorization: Bearer VOTRE_CLE</code>. Documentation : <code>api/v1</code>.</p>
  <?php if ($newToken): ?>
    <div class="flash flash-success">
      Nouvelle clé créée. Copiez-la maintenant, elle ne sera plus affichée :
      <code class="token" data-copy><?= e($newToken) ?></code>
    </div>
  <?php endif; ?>
  <?php if ($apiTokens): ?>
    <table class="table">
      <thead><tr><th>Nom</th><th>Créée le</th><th>Dernière utilisation</th><th><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($apiTokens as $t): ?>
        <tr>
          <td><?= e($t['name']) ?></td>
          <td><?= e(date_short(new DateTimeImmutable($t['created_at']))) ?></td>
          <td><?= $t['last_used_at'] ? e(date_short(new DateTimeImmutable($t['last_used_at'])) . ' ' . substr($t['last_used_at'], 11, 5)) : '<span class="muted">jamais</span>' ?></td>
          <td class="right">
            <form method="post" class="inline" data-confirm="Révoquer la clé « <?= e($t['name']) ?> » ? Les applications qui l'utilisent n'auront plus accès.">
              <?= csrf_field() ?>
              <input type="hidden" name="token_id" value="<?= (int)$t['id'] ?>">
              <button type="submit" name="action" value="api_revoke" class="btn btn-small btn-danger">Révoquer</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  <form method="post" class="cat-form">
    <?= csrf_field() ?>
    <input type="text" name="token_name" maxlength="60" placeholder="Nom de la clé (ex. Appli mobile)" aria-label="Nom de la clé">
    <input type="password" name="current_password" required autocomplete="current-password" placeholder="Votre mot de passe" aria-label="Votre mot de passe, pour confirmer">
    <button type="submit" name="action" value="api_create" class="btn">Créer une clé</button>
  </form>
</section>

<section class="card form-wide">
  <h2>Mes données</h2>
  <p class="muted small">Téléchargez une copie de tout ce que l'application conserve sur vous : profil, catégories, créneaux, tâches (fichier JSON). Les mots de passe et clés ne sont jamais inclus.</p>
  <a class="btn" href="<?= url('export-data') ?>">Télécharger mes données</a>
  <?php
    $st = db()->prepare('SELECT COUNT(*) AS n, MAX(viewed_at) AS last FROM admin_views WHERE user_id = ? AND viewed_at > NOW() - INTERVAL 1 YEAR');
    $st->execute([$uid]);
    $adminViews = $st->fetch();
  ?>
  <?php /*
  <p class="muted small">
    <!--?php if ((int)$adminViews['n'] === 0): ?-->
      Aucun administrateur n'a consulté votre compte depuis un an.
    <!?php else: ?>
      Votre compte a été consulté <?= (int)$adminViews['n'] ?> fois par l'administration depuis un an, la dernière fois le <?= e(date('d/m/Y à H:i', strtotime($adminViews['last']))) ?>.
    <?php endif; ?>
    <a href="<?= url('donnees') ?>">Ce que l'administration peut voir</a>
  </p>
  */ ?>      
</section>

<form method="post" class="card danger-zone form-grid" data-confirm="Supprimer définitivement votre compte et tout votre emploi du temps ?">
  <?= csrf_field() ?>
  <h2 class="span-2">Supprimer mon compte</h2>
  <p class="span-2 muted">Tous vos créneaux, tâches et catégories seront effacés. Cette action est irréversible.</p>
  <label class="span-2">Mot de passe
    <input type="password" name="confirm_password" required autocomplete="current-password">
  </label>
  <div class="span-2 actions">
    <button type="submit" name="action" value="delete" class="btn btn-danger">Supprimer mon compte</button>
  </div>
</form>
</div>
<?php render_footer();
