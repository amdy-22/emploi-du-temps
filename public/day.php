<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$day = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$k = $day->format('Y-m-d');

$occs = occurrences_between($uid, $day, $day);
$byDay = occurrences_by_day($occs, $day, $day);
$taskCounts = open_task_counts($uid);

// Tâches à rendre ce jour-là
$st = db()->prepare(
    'SELECT t.*, e.title AS event_title FROM tasks t LEFT JOIN events e ON e.id = t.event_id
      WHERE t.user_id = ? AND (t.due_date = ? OR t.occ_date = ?) ORDER BY t.done_at IS NOT NULL, t.id'
);
$st->execute([$uid, $k, $k]);
$dayTasks = $st->fetchAll();

render_header(date_fr($day), $user, 'day');
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?date=<?= $day->modify('-1 day')->format('Y-m-d') ?>" aria-label="Jour précédent">‹</a>
    <a class="btn" href="<?= url('day') ?>">Aujourd'hui</a>
    <a class="btn" href="?date=<?= $day->modify('+1 day')->format('Y-m-d') ?>" aria-label="Jour suivant">›</a>
    <h1 class="view-title"><?= e(date_fr($day)) ?></h1>
  </div>
  <div class="toolbar-right">
    <?= view_switch('day', $day) ?>
    <form method="get" class="inline">
      <input type="date" name="date" value="<?= e($k) ?>" data-autosubmit aria-label="Aller à la date">
    </form>
    <button type="button" class="btn" data-print>Imprimer / PDF</button>
    <a class="btn btn-primary" href="<?= url('event') ?>?date=<?= e($k) ?>">+ Nouveau</a>
  </div>
</div>
<p class="print-only print-title"><?= e($user['name']) ?> · <?= e(date_fr($day)) ?></p>

<?php render_summary($occs, $day, $day); ?>

<div class="day-layout">
  <div>
    <?php render_time_grid([$day], $byDay, $user, $taskCounts); ?>
  </div>
  <aside class="card day-side">
    <h2>Tâches du jour</h2>
    <?php if (!$dayTasks): ?><p class="muted small">Aucune tâche pour ce jour.</p><?php endif; ?>
    <ul class="task-list">
      <?php foreach ($dayTasks as $t): ?>
        <li class="<?= $t['done_at'] ? 'is-done' : '' ?>">
          <form method="post" action="<?= url('tasks') ?>" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <input type="hidden" name="back" value="day?date=<?= e($k) ?>">
            <button type="submit" name="action" value="toggle" class="check-btn" aria-label="Cocher"><?= $t['done_at'] ? '☑' : '☐' ?></button>
          </form>
          <span><?= e($t['title']) ?><?php if ($t['event_title']): ?> <small class="muted">· <?= e($t['event_title']) ?></small><?php endif; ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="<?= url('tasks') ?>" class="task-add">
      <?= csrf_field() ?>
      <input type="hidden" name="due_date" value="<?= e($k) ?>">
      <input type="hidden" name="back" value="day?date=<?= e($k) ?>">
      <input type="text" name="title" maxlength="200" placeholder="Nouvelle tâche pour ce jour" required>
      <button type="submit" name="action" value="create" class="btn btn-small">Ajouter</button>
    </form>
  </aside>
</div>
<?php render_footer();
