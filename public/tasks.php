<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

/** Retour uniquement vers une page interne (évite les redirections ouvertes). */
function safe_back(string $b): string
{
    return preg_match('#^(day|week|event|tasks|month|list)(\?[^\s]*)?$#', $b) ? $b : 'tasks';
}

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $back = safe_back(input('back', 'tasks'));
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'create') {
        $eventId = (int)($_POST['event_id'] ?? 0) ?: null;
        $occDate = parse_date(input('occ_date'))?->format('Y-m-d');
        $err = create_task($uid, input('title'), input('due_date') ?: null, $eventId, $occDate);
        flash($err ? 'error' : 'success', $err ?? 'Tâche ajoutée.');
    } elseif ($action === 'toggle') {
        toggle_task($uid, $id);
    } elseif ($action === 'delete') {
        delete_task($uid, $id);
        flash('success', 'Tâche supprimée.');
    }
    redirect($back);
}

$tasks = list_tasks($uid);
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$groups = ['En retard' => [], "Aujourd'hui" => [], 'À venir' => [], 'Sans date' => [], 'Terminées (14 derniers jours)' => []];
foreach ($tasks as $t) {
    if ($t['done_at']) $groups['Terminées (14 derniers jours)'][] = $t;
    elseif (!$t['due_date']) $groups['Sans date'][] = $t;
    elseif ($t['due_date'] < $today) $groups['En retard'][] = $t;
    elseif ($t['due_date'] === $today) $groups["Aujourd'hui"][] = $t;
    else $groups['À venir'][] = $t;
}

render_header('Tâches', $user, 'tasks');
?>
<div class="page-head">
  <h1>Tâches</h1>
  <p class="muted">Devoirs, choses à préparer... Vous pouvez aussi lier une tâche à un créneau depuis sa fiche.</p>
</div>

<form method="post" class="card task-add task-add-big">
  <?= csrf_field() ?>
  <input type="text" name="title" maxlength="200" placeholder="Nouvelle tâche" required>
  <input type="date" name="due_date" aria-label="Pour le">
  <button type="submit" name="action" value="create" class="btn btn-primary">Ajouter</button>
</form>

<?php foreach ($groups as $label => $list): if (!$list) continue; ?>
  <section class="card">
    <h2 class="<?= $label === 'En retard' ? 'text-danger' : '' ?>"><?= e($label) ?> <span class="muted small">(<?= count($list) ?>)</span></h2>
    <ul class="task-list">
      <?php foreach ($list as $t): ?>
        <li class="<?= $t['done_at'] ? 'is-done' : '' ?>">
          <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <button type="submit" name="action" value="toggle" class="check-btn" aria-label="Cocher"><?= $t['done_at'] ? '☑' : '☐' ?></button>
          </form>
          <span class="task-title">
            <?= e($t['title']) ?>
            <?php if ($t['due_date']): ?><small class="muted">· <?= e(date_short(new DateTimeImmutable($t['due_date']))) ?></small><?php endif; ?>
            <?php if ($t['event_id']): ?>
              <a class="task-ev small" href="<?= url('event') ?>?id=<?= (int)$t['event_id'] ?><?= $t['occ_date'] ? '&amp;occ=' . e($t['occ_date']) : '' ?>"><i style="background: <?= e($t['event_color'] ?: '#64748b') ?>"></i><?= e($t['event_title']) ?></a>
            <?php endif; ?>
          </span>
          <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <button type="submit" name="action" value="delete" class="link muted" aria-label="Supprimer">✕</button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>

<?php if (!$tasks): ?>
  <div class="card empty"><p class="muted">Aucune tâche pour le moment.</p></div>
<?php endif; ?>
<?php render_footer();
