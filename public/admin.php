<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_admin();
$me = (int)$user['id'];

if (is_post()) {
    csrf_check();
    $id = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $back = 'admin' . (!empty($_POST['q']) ? '?q=' . urlencode((string)$_POST['q']) : '');

    if ($id === $me && in_array($action, ['disable', 'delete'], true)) {
        flash('error', 'Vous ne pouvez pas faire cela sur votre propre compte.');
        redirect($back);
    }
    $st = db()->prepare('SELECT email FROM users WHERE id = ?');
    $st->execute([$id]);
    $email = $st->fetchColumn();
    if ($email === false) redirect($back);

    switch ($action) {
        case 'disable':
            db()->prepare('UPDATE users SET disabled_at = NOW() WHERE id = ?')->execute([$id]);
            db()->prepare('DELETE FROM api_tokens WHERE user_id = ?')->execute([$id]);
            flash('success', "Compte $email désactivé.");
            break;
        case 'enable':
            db()->prepare('UPDATE users SET disabled_at = NULL WHERE id = ?')->execute([$id]);
            flash('success', "Compte $email réactivé.");
            break;
        case 'verify':
            db()->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$id]);
            flash('success', "Adresse $email marquée comme vérifiée.");
            break;
        case 'delete':
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            flash('success', "Compte $email supprimé avec toutes ses données.");
            break;
    }
    redirect($back);
}

$stats = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM users WHERE email_verified_at IS NOT NULL) AS verified,
        (SELECT COUNT(*) FROM users WHERE created_at > NOW() - INTERVAL 7 DAY) AS new7,
        (SELECT COUNT(*) FROM users WHERE last_login_at > NOW() - INTERVAL 7 DAY) AS active7,
        (SELECT COUNT(*) FROM users WHERE disabled_at IS NOT NULL) AS disabled,
        (SELECT COUNT(*) FROM events) AS events,
        (SELECT COUNT(*) FROM tasks) AS tasks"
)->fetch();

$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 50;
$where = '1';
$params = [];
if ($q !== '') {
    $where = '(u.email LIKE ? OR u.name LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params = [$like, $like];
}
$st = db()->prepare("SELECT COUNT(*) FROM users u WHERE $where");
$st->execute($params);
$count = (int)$st->fetchColumn();
$st = db()->prepare(
    "SELECT u.id, u.name, u.email, u.created_at, u.last_login_at, u.email_verified_at, u.disabled_at, u.is_admin,
            (SELECT COUNT(*) FROM events e WHERE e.user_id = u.id) AS n_events
       FROM users u WHERE $where ORDER BY u.created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per)
);
$st->execute($params);
$users = $st->fetchAll();

// Dernier passage du cron des rappels (prévu toutes les 5 minutes)
$cron = db()->query("SELECT value, updated_at, TIMESTAMPDIFF(MINUTE, updated_at, NOW()) AS ago
                       FROM app_state WHERE name = 'cron_reminders'")->fetch() ?: null;
$cronLate = !$cron || (int)$cron['ago'] > 15;
$backup = db()->query("SELECT value, updated_at, TIMESTAMPDIFF(HOUR, updated_at, NOW()) AS ago
                         FROM app_state WHERE name = 'backup'")->fetch() ?: null;

// Journal des échecs d'envoi (emails, notifications)
try {
    $logs = db()->query('SELECT level, source, message, created_at FROM app_log ORDER BY id DESC LIMIT 30')->fetchAll();
    $logs24 = (int)db()->query('SELECT COUNT(*) FROM app_log WHERE created_at > NOW() - INTERVAL 1 DAY')->fetchColumn();
} catch (PDOException) {
    $logs = null;   // migration v6 pas encore faite
    $logs24 = 0;
}

// Base en retard sur le code (migration oubliée après une mise à jour)
$dbVersion = schema_current_version();
$codeVersion = schema_target_version();

// Ce que l'application voit de la connexion (proxy de l'hébergeur, HTTPS, IP)
$conn = [
    'ip'       => client_ip(),
    'remote'   => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    'proxy'    => from_trusted_proxy(),
    'https'    => request_is_https(),
    'fwdProto' => (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''),
];
$wantHttps = str_starts_with((string)config('app.url', ''), 'https://');
// En production (app.url en https) : HTTPS invisible, ou seule l'adresse du proxy connue
$connProblem = $wantHttps && (!$conn['https'] || ($conn['proxy'] && $conn['ip'] === $conn['remote']));

$fmt = fn(?string $dt) => $dt ? date_short(new DateTimeImmutable($dt)) . ' ' . substr($dt, 0, 4) : '–';

render_header('Administration', $user, 'admin');
?>
<div class="page-head">
  <h1>Administration</h1>
  <p class="muted">Vue d'ensemble des comptes. Cliquez sur un nom pour voir tout le compte, en lecture seule : chaque consultation est enregistrée et visible par l'utilisateur.</p>
</div>

<?php if (trim((string)config('app.url', '')) === ''): ?>
<div class="flash flash-error" role="alert">
  <strong>Aucun email ne part :</strong> renseignez <code>app.url</code> (adresse publique du site) dans <code>config/config.php</code>.
</div>
<?php endif; ?>
<?php if ($dbVersion < $codeVersion): ?>
<div class="flash flash-error" role="alert">
  <strong>Base de données à mettre à jour</strong> (version <?= $dbVersion ?>, le code attend la version <?= $codeVersion ?>).
  Lancez <code>php cron/migrate.php</code> sur le serveur.
</div>
<?php endif; ?>
<div class="flash <?= $cronLate ? 'flash-error' : 'flash-success' ?> cron-status" role="status">
  <?php if (!$cron): ?>
    <strong>Rappels : le cron n'est jamais passé.</strong> Aucun rappel ne part. Créez la tâche planifiée
    <code>php <?= e(dirname(__DIR__)) ?>/cron/reminders.php</code> toutes les 5 minutes.
  <?php elseif ($cronLate): ?>
    <strong>Rappels : le cron ne tourne plus</strong> depuis <?= e((int)$cron['ago'] >= 2880 ? intdiv((int)$cron['ago'], 1440) . ' jours' : duration_label((int)$cron['ago'])) ?> (dernier passage le <?= e(date('d/m à H:i', strtotime($cron['updated_at']))) ?>).
    Les rappels ne partent pas : vérifiez la tâche planifiée.
  <?php else: ?>
    Rappels : dernier passage du cron il y a <?= (int)$cron['ago'] ?> min (<?= e($cron['value']) ?>).
  <?php endif; ?>
</div>

<div class="flash <?= !$backup || (int)$backup['ago'] > 48 ? 'flash-warn' : 'flash-success' ?>" role="status">
  <?php if (!$backup): ?>
    <strong>Aucune sauvegarde automatique.</strong> Planifiez <code>php <?= e(dirname(__DIR__)) ?>/cron/backup.php</code> une fois par jour.
  <?php else: ?>
    Dernière sauvegarde il y a <?= (int)$backup['ago'] < 1 ? 'moins d\'une heure' : (int)$backup['ago'] . ' h' ?> : <?= e($backup['value']) ?>.
  <?php endif; ?>
</div>

<details class="card log-card"<?= $connProblem ? ' open' : '' ?>>
  <summary>
    <strong>Connexion vue par l'application</strong>
    <?php if ($connProblem): ?><span class="badge badge-danger">réglage à corriger</span>
    <?php else: ?><span class="badge badge-ok">HTTPS et IP reconnus</span><?php endif; ?>
  </summary>
  <ul class="small">
    <li>Votre adresse IP vue par l'application : <code><?= e($conn['ip']) ?></code> (connexion reçue de <code><?= e($conn['remote']) ?></code><?= $conn['proxy'] ? ', proxy de l\'hébergeur reconnu' : '' ?>)</li>
    <li>HTTPS : <?= $conn['https'] ? 'oui, cookie de session <code>Secure</code> et en-tête HSTS actifs' : '<strong>non</strong>' ?><?= $conn['fwdProto'] !== '' ? ' (le proxy indique <code>' . e($conn['fwdProto']) . '</code>)' : '' ?></li>
  </ul>
  <?php if ($connProblem): ?>
    <p class="small">Le site est en HTTPS mais l'application ne le voit pas, ou ne voit que l'adresse du proxy :
    les limites par IP seraient partagées par tous les visiteurs et le cookie partirait sans <code>Secure</code>.
    Indiquez l'adresse du proxy dans <code>app.trust_proxy</code> (voir <code>config.example.php</code>).</p>
  <?php endif; ?>
</details>

<div class="stat-cards">
  <div class="card stat"><span class="muted small">Inscrits</span><strong><?= (int)$stats['users'] ?></strong></div>
  <div class="card stat"><span class="muted small">Emails vérifiés</span><strong><?= (int)$stats['verified'] ?></strong></div>
  <div class="card stat"><span class="muted small">Nouveaux (7 j)</span><strong><?= (int)$stats['new7'] ?></strong></div>
  <div class="card stat"><span class="muted small">Actifs (7 j)</span><strong><?= (int)$stats['active7'] ?></strong></div>
  <div class="card stat"><span class="muted small">Désactivés</span><strong><?= (int)$stats['disabled'] ?></strong></div>
  <div class="card stat"><span class="muted small">Créneaux / tâches</span><strong><?= (int)$stats['events'] ?> / <?= (int)$stats['tasks'] ?></strong></div>
</div>

<details class="card log-card"<?= $logs24 ? ' open' : '' ?>>
  <summary>
    <strong>Journal des échecs d'envoi</strong>
    <?php if ($logs === null): ?><span class="badge badge-warn">migration v6 à faire</span>
    <?php elseif ($logs24): ?><span class="badge badge-danger"><?= $logs24 ?> dans les dernières 24 h</span>
    <?php else: ?><span class="badge badge-ok">aucun échec récent</span><?php endif; ?>
  </summary>
  <?php if ($logs): ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Date</th><th>Type</th><th>Détail</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="small nowrap"><?= e(date('d/m H:i', strtotime($l['created_at']))) ?></td>
          <td><span class="badge"><?= e($l['source'] === 'email' ? 'email' : ($l['source'] === 'push' ? 'notification' : $l['source'])) ?></span></td>
          <td class="small"><?= e($l['message']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small">Les entrées de plus de 30 jours sont effacées par le cron.</p>
  <?php elseif ($logs !== null): ?>
  <p class="muted small">Rien à signaler : tous les emails et notifications sont partis.</p>
  <?php endif; ?>
</details>

<form method="get" class="filters">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Rechercher un nom ou un email">
  <button class="btn" type="submit">Rechercher</button>
</form>

<div class="card table-wrap">
  <table class="table">
    <thead><tr><th>Utilisateur</th><th>Inscrit</th><th>Dernière connexion</th><th>Créneaux</th><th>Statut</th><th><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr class="<?= $u['disabled_at'] ? 'is-disabled' : '' ?>">
        <td><a href="<?= url('admin-user') ?>?id=<?= (int)$u['id'] ?>"><strong><?= e($u['name']) ?></strong></a><?= $u['is_admin'] ? ' <span class="badge">admin</span>' : '' ?><br><span class="muted small"><?= e($u['email']) ?></span></td>
        <td class="small"><?= e($fmt($u['created_at'])) ?></td>
        <td class="small"><?= e($fmt($u['last_login_at'])) ?></td>
        <td><?= (int)$u['n_events'] ?></td>
        <td class="small">
          <?php if ($u['disabled_at']): ?><span class="badge badge-danger">désactivé</span>
          <?php elseif (!$u['email_verified_at']): ?><span class="badge badge-warn">non vérifié</span>
          <?php else: ?><span class="badge badge-ok">actif</span><?php endif; ?>
        </td>
        <td class="right nowrap">
          <?php if ((int)$u['id'] !== $me): ?>
          <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <?php if (!$u['email_verified_at']): ?>
              <button type="submit" name="action" value="verify" class="btn btn-small">Vérifier</button>
            <?php endif; ?>
            <?php if ($u['disabled_at']): ?>
              <button type="submit" name="action" value="enable" class="btn btn-small">Réactiver</button>
            <?php else: ?>
              <button type="submit" name="action" value="disable" class="btn btn-small btn-warn">Désactiver</button>
            <?php endif; ?>
          </form>
          <form method="post" class="inline" data-confirm="Supprimer définitivement le compte <?= e($u['email']) ?> et toutes ses données ?">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <button type="submit" name="action" value="delete" class="btn btn-small btn-danger">Supprimer</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($count > $per): ?>
    <div class="pager">
      <?php for ($p = 1; $p <= (int)ceil($count / $per); $p++): ?>
        <a class="btn btn-small <?= $p === $page ? 'btn-primary' : '' ?>" href="?page=<?= $p ?><?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
</div>
<?php render_footer();
