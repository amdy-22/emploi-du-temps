<?php
declare(strict_types=1);
// Administration : fiche complète d'un compte, en lecture seule.
// Chaque consultation est enregistrée (admin_views) et visible par l'utilisateur dans Compte.
require __DIR__ . '/../app/bootstrap.php';
$admin = require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT id, name, email, week_start_hour, week_end_hour, email_verified_at, created_at, last_login_at,
                            disabled_at, is_admin, ical_token_hash IS NOT NULL AS has_ical
                       FROM users WHERE id = ?');
$st->execute([$id]);
$u = $st->fetch();
if (!$u) {
    flash('error', 'Compte introuvable.');
    redirect('admin');
}

function admin_rows(string $sql, array $params): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

// Trace de la consultation (une ligne par consultation, gardée 1 an)
if ($id !== (int)$admin['id']) {
    db()->prepare('INSERT INTO admin_views (admin_id, user_id) VALUES (?, ?)')->execute([(int)$admin['id'], $id]);
}

// Export JSON de tout le compte, comme « Télécharger mes données » de l'utilisateur
if (($_GET['export'] ?? '') === '1') {
    $data = [
        'export'     => ['application' => app_name(), 'date' => date(DATE_ATOM), 'par_admin' => $admin['email']],
        'profil'     => array_diff_key($u, ['has_ical' => 1]),
        'categories' => admin_rows('SELECT id, name, color FROM categories WHERE user_id = ? ORDER BY name', [$id]),
        'creneaux'   => admin_rows('SELECT * FROM events WHERE user_id = ? ORDER BY start_date, start_time', [$id]),
        'occurrences_supprimees' => admin_rows('SELECT x.event_id, x.exception_date FROM event_exceptions x
                                                JOIN events e ON e.id = x.event_id WHERE e.user_id = ?', [$id]),
        'taches'     => admin_rows('SELECT id, event_id, occ_date, title, due_date, done_at, created_at FROM tasks WHERE user_id = ? ORDER BY id', [$id]),
        'cles_api'   => admin_rows('SELECT name, created_at, last_used_at FROM api_tokens WHERE user_id = ? ORDER BY id', [$id]),
        'appareils'  => admin_rows('SELECT user_agent, created_at, last_used_at FROM push_subscriptions WHERE user_id = ? ORDER BY id', [$id]),
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="compte-' . $id . '-' . date('Y-m-d') . '.json"');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$cats = admin_rows('SELECT c.id, c.name, c.color, COUNT(e.id) AS n FROM categories c
                     LEFT JOIN events e ON e.category_id = c.id WHERE c.user_id = ? GROUP BY c.id ORDER BY c.name', [$id]);
$catName = array_column($cats, 'name', 'id');

// Créneaux : à venir et récurrents d'abord, puis passés ; 50 par page
$perPage = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$nEvents = (int)admin_rows('SELECT COUNT(*) AS n FROM events WHERE user_id = ?', [$id])[0]['n'];
$events = admin_rows('SELECT * FROM events WHERE user_id = ?
                       ORDER BY (recurrence <> \'none\' OR start_date >= CURDATE()) DESC,
                                CASE WHEN start_date >= CURDATE() THEN start_date END ASC, start_date DESC, start_time
                       LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), [$id]);
$pages = max(1, (int)ceil($nEvents / $perPage));

$tasks = admin_rows('SELECT t.*, e.title AS event_title FROM tasks t LEFT JOIN events e ON e.id = t.event_id
                      WHERE t.user_id = ? ORDER BY t.done_at IS NOT NULL, t.due_date IS NULL, t.due_date, t.id DESC LIMIT 200', [$id]);
$devices = admin_rows('SELECT endpoint, user_agent, created_at, last_used_at FROM push_subscriptions WHERE user_id = ? ORDER BY id DESC', [$id]);
$keys = admin_rows('SELECT name, created_at, last_used_at FROM api_tokens WHERE user_id = ? ORDER BY id DESC', [$id]);
$fails = admin_rows('SELECT ip, attempted_at FROM login_attempts WHERE email = ? ORDER BY attempted_at DESC LIMIT 20', [$u['email']]);
$knownIps = (int)admin_rows('SELECT COUNT(*) AS n FROM login_known_ips WHERE user_id = ?', [$id])[0]['n'];
$reminders = (int)admin_rows('SELECT COUNT(*) AS n FROM reminder_log r JOIN events e ON e.id = r.event_id WHERE e.user_id = ?', [$id])[0]['n'];
$views = admin_rows('SELECT v.viewed_at, a.name FROM admin_views v LEFT JOIN users a ON a.id = v.admin_id
                      WHERE v.user_id = ? ORDER BY v.id DESC LIMIT 10', [$id]);

$fmt = fn(?string $dt) => $dt ? date('d/m/Y H:i', strtotime($dt)) : '–';
$days = ['', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'];

render_header('Compte de ' . $u['name'], $admin, 'admin');
?>
<p><a href="<?= url('admin') ?>">← Tous les comptes</a></p>

<div class="flash flash-info" role="note">
  Lecture seule. Cette consultation est enregistrée et <?= e($u['name']) ?> la voit dans sa page Compte.
</div>

<section class="card">
  <h1><?= e($u['name']) ?> <?= $u['is_admin'] ? '<span class="badge">admin</span>' : '' ?>
    <?php if ($u['disabled_at']): ?><span class="badge badge-danger">désactivé</span>
    <?php elseif (!$u['email_verified_at']): ?><span class="badge badge-warn">non vérifié</span>
    <?php else: ?><span class="badge badge-ok">actif</span><?php endif; ?></h1>
  <div class="table-wrap" tabindex="0" role="region" aria-label="Profil">
    <table class="table">
      <tbody>
        <tr><th scope="row">Email</th><td><?= e($u['email']) ?></td></tr>
        <tr><th scope="row">Inscrit le</th><td><?= e($fmt($u['created_at'])) ?></td></tr>
        <tr><th scope="row">Email confirmé le</th><td><?= e($fmt($u['email_verified_at'])) ?></td></tr>
        <tr><th scope="row">Dernière connexion</th><td><?= e($fmt($u['last_login_at'])) ?></td></tr>
        <?php if ($u['disabled_at']): ?><tr><th scope="row">Désactivé le</th><td><?= e($fmt($u['disabled_at'])) ?></td></tr><?php endif; ?>
        <tr><th scope="row">Grille affichée</th><td><?= (int)$u['week_start_hour'] ?> h à <?= (int)$u['week_end_hour'] ?> h</td></tr>
        <tr><th scope="row">Abonnement agenda (lien iCal)</th><td><?= $u['has_ical'] ? 'actif' : 'aucun' ?></td></tr>
        <tr><th scope="row">Rappels envoyés (7 derniers jours)</th><td><?= $reminders ?></td></tr>
        <tr><th scope="row">Adresses de connexion connues</th><td><?= $knownIps ?> (gardées sous forme d'empreinte, illisibles)</td></tr>
      </tbody>
    </table>
  </div>
  <p><a class="btn" href="<?= url('admin-user') ?>?id=<?= $id ?>&amp;export=1">Télécharger toutes ses données (JSON)</a></p>
</section>

<section class="card">
  <h2>Catégories <span class="muted small">(<?= count($cats) ?>)</span></h2>
  <?php if (!$cats): ?><p class="muted">Aucune catégorie.</p><?php else: ?>
  <ul class="cat-list">
    <?php foreach ($cats as $c): ?>
      <li><span class="dot" style="background: <?= e($c['color']) ?>"></span> <?= e($c['name']) ?> <span class="muted small">(<?= (int)$c['n'] ?>)</span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section class="card" id="creneaux">
  <h2>Créneaux <span class="muted small">(<?= $nEvents ?>)</span></h2>
  <?php if (!$events): ?><p class="muted">Aucun créneau.</p><?php else: ?>
  <div class="table-wrap" tabindex="0" role="region" aria-label="Créneaux">
    <table class="table">
      <thead><tr><th>Titre</th><th>Date</th><th>Horaire</th><th>Répétition</th><th>Catégorie</th><th>Lieu</th><th>Rappel</th><th>Notes</th></tr></thead>
      <tbody>
      <?php foreach ($events as $ev): ?>
        <tr>
          <td><strong><?= e($ev['title']) ?></strong><?= $ev['parent_id'] ? ' <span class="badge">occurrence modifiée</span>' : '' ?></td>
          <td class="nowrap small"><?= e(date('d/m/Y', strtotime($ev['start_date']))) ?></td>
          <td class="nowrap small"><?= e(substr($ev['start_time'], 0, 5) . ' – ' . substr($ev['end_time'], 0, 5)) ?><?= (int)$ev['end_offset_days'] ? ' (+' . (int)$ev['end_offset_days'] . ' j)' : '' ?></td>
          <td class="small"><?php if ($ev['recurrence'] === 'weekly'):
              $wd = implode(', ', array_map(fn($d) => $days[(int)$d] ?? '', array_filter(explode(',', (string)$ev['weekdays']))));
              echo e(($ev['week_interval'] > 1 ? 'une semaine sur ' . (int)$ev['week_interval'] : 'chaque semaine') . ($wd ? " ($wd)" : '')
                  . ($ev['repeat_until'] ? ' jusqu\'au ' . date('d/m/Y', strtotime($ev['repeat_until'])) : ''));
            else: ?>–<?php endif; ?></td>
          <td class="small"><?= e($catName[$ev['category_id']] ?? '–') ?></td>
          <td class="small"><?= e($ev['location'] ?: '–') ?></td>
          <td class="small nowrap"><?= $ev['reminder_minutes'] !== null ? e(duration_label((int)$ev['reminder_minutes'])) . ' avant' : '–' ?></td>
          <td class="small"><?= $ev['notes'] ? nl2br(e($ev['notes'])) : '–' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="Pages des créneaux">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <a class="btn<?= $p === $page ? ' btn-primary' : '' ?>" href="<?= url('admin-user') ?>?id=<?= $id ?>&amp;page=<?= $p ?>#creneaux"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= $p ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Tâches <span class="muted small">(<?= count($tasks) ?><?= count($tasks) === 200 ? ' premières' : '' ?>)</span></h2>
  <?php if (!$tasks): ?><p class="muted">Aucune tâche.</p><?php else: ?>
  <div class="table-wrap" tabindex="0" role="region" aria-label="Tâches">
    <table class="table">
      <thead><tr><th>Tâche</th><th>Échéance</th><th>Liée au créneau</th><th>État</th></tr></thead>
      <tbody>
      <?php foreach ($tasks as $t): ?>
        <tr>
          <td><?= e($t['title']) ?></td>
          <td class="small nowrap"><?= $t['due_date'] ? e(date('d/m/Y', strtotime($t['due_date']))) : '–' ?></td>
          <td class="small"><?= e($t['event_title'] ?? '–') ?></td>
          <td class="small"><?= $t['done_at'] ? 'faite le ' . e(date('d/m/Y', strtotime($t['done_at']))) : 'à faire' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Appareils et accès</h2>
  <h3 class="small">Appareils abonnés aux notifications (<?= count($devices) ?>)</h3>
  <?php if (!$devices): ?><p class="muted small">Aucun.</p><?php else: ?>
  <div class="table-wrap" tabindex="0" role="region" aria-label="Appareils abonnés">
    <table class="table">
      <thead><tr><th>Appareil</th><th>Service</th><th>Abonné le</th><th>Dernier envoi</th></tr></thead>
      <tbody>
      <?php foreach ($devices as $d): ?>
        <tr>
          <td class="small"><?= e(mb_substr((string)$d['user_agent'], 0, 90) ?: 'inconnu') ?></td>
          <td class="small"><?= e((string)parse_url($d['endpoint'], PHP_URL_HOST)) ?></td>
          <td class="small nowrap"><?= e($fmt($d['created_at'])) ?></td>
          <td class="small nowrap"><?= e($fmt($d['last_used_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <h3 class="small">Clés API (<?= count($keys) ?>)</h3>
  <?php if (!$keys): ?><p class="muted small">Aucune.</p><?php else: ?>
  <ul class="small">
    <?php foreach ($keys as $k): ?>
      <li><?= e($k['name']) ?> : créée le <?= e($fmt($k['created_at'])) ?>, dernière utilisation <?= e($fmt($k['last_used_at'])) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <h3 class="small">Échecs de connexion récents (<?= count($fails) ?>)</h3>
  <?php if (!$fails): ?><p class="muted small">Aucun.</p><?php else: ?>
  <ul class="small">
    <?php foreach ($fails as $f): ?><li><?= e($fmt($f['attempted_at'])) ?> depuis <code><?= e($f['ip']) ?></code></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p class="muted small">Le mot de passe, les clés API et l'adresse complète des appareils ne sont jamais affichés : ils sont stockés sous une forme illisible ou servent de secret.</p>
</section>

<section class="card">
  <h2>Consultations de ce compte par l'administration</h2>
  <ul class="small">
    <?php foreach ($views as $v): ?><li><?= e($fmt($v['viewed_at'])) ?> par <?= e($v['name'] ?? 'un administrateur supprimé') ?></li><?php endforeach; ?>
  </ul>
</section>
<?php render_footer();
