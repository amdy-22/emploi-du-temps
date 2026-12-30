<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$ref = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$monday = monday_of($ref);
$sunday = $monday->modify('+6 days');
$today = (new DateTimeImmutable('today'))->format('Y-m-d');

$occs = occurrences_between($uid, $monday, $sunday);
$byDay = occurrences_by_day($occs, $monday, $sunday);
$taskCounts = open_task_counts($uid);

$days = [];
for ($i = 0; $i < 7; $i++) $days[] = $monday->modify("+$i days");

$title = $monday->format('n') === $sunday->format('n')
    ? 'Du ' . (int)$monday->format('j') . ' au ' . (int)$sunday->format('j') . ' ' . MOIS[(int)$sunday->format('n')] . ' ' . $sunday->format('Y')
    : 'Du ' . (int)$monday->format('j') . ' ' . MOIS[(int)$monday->format('n')] . ' au ' . date_fr($sunday, false);

render_header('Semaine', $user, 'week');
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?date=<?= $monday->modify('-7 days')->format('Y-m-d') ?>" aria-label="Semaine précédente">‹</a>
    <a class="btn" href="<?= url('week') ?>">Aujourd'hui</a>
    <a class="btn" href="?date=<?= $monday->modify('+7 days')->format('Y-m-d') ?>" aria-label="Semaine suivante">›</a>
    <h1 class="view-title"><?= e($title) ?></h1>
  </div>
  <div class="toolbar-right">
    <?= view_switch('week', $ref) ?>
    <form method="get" class="inline">
      <input type="date" name="date" value="<?= e($ref->format('Y-m-d')) ?>" data-autosubmit aria-label="Aller à la date">
    </form>
<?php ob_start(); ?>
    <button type="button" class="btn" data-print>Imprimer / PDF</button>
    <a class="btn" href="<?= url('ics') ?>?date=<?= e($monday->format('Y-m-d')) ?>" title="Fichier à importer dans Google Agenda, Outlook ou l'agenda du téléphone">Exporter (.ics)</a>
    <form method="post" action="<?= url('copy-week') ?>" class="inline"
          data-confirm="Copier les créneaux ponctuels de cette semaine vers la semaine suivante ?">
      <?= csrf_field() ?>
      <input type="hidden" name="date" value="<?= e($monday->format('Y-m-d')) ?>">
      <button type="submit" class="btn" title="Les créneaux récurrents se répètent déjà">Copier → semaine suivante</button>
    </form>
<?php $tools = ob_get_clean(); ?>
    <span class="tools-inline"><?= $tools ?></span>
    <details class="tools-menu">
      <summary class="btn" aria-label="Autres actions">⋯</summary>
      <div class="tools-menu-panel"><?= $tools ?></div>
    </details>
    <a class="btn btn-primary" href="<?= url('event') ?>?date=<?= e($ref->format('Y-m-d')) ?>">+ Nouveau</a>
  </div>
</div>
<p class="print-only print-title"><?= e($user['name']) ?> · <?= e($title) ?></p>

<?php render_summary($occs, $monday, $sunday); ?>

<div class="desktop-only">
  <?php render_time_grid($days, $byDay, $user, $taskCounts); ?>
  <p class="hint muted small">Astuce : faites glisser un créneau pour le déplacer, ou tirez son bord inférieur pour changer sa durée. Flèches ← → pour changer de semaine, T pour revenir à aujourd'hui.</p>
</div>

<div class="mobile-only">
  <?php foreach ($days as $d):
      $k = $d->format('Y-m-d');
      $list = array_filter($occs, fn($o) => max($o['start_dt']->format('Y-m-d'), $monday->format('Y-m-d')) === $k); ?>
    <section class="agenda-day <?= $k === $today ? 'is-today' : '' ?>">
      <header>
        <h2><a href="<?= url('day') ?>?date=<?= e($k) ?>"><?= e(date_fr($d)) ?></a></h2>
        <a href="<?= url('event') ?>?date=<?= e($k) ?>" class="btn btn-small" aria-label="Ajouter">+</a>
      </header>
      <?php if (!$list): ?><p class="muted small">Rien de prévu.</p><?php endif; ?>
      <?php render_agenda_items($list, $taskCounts); ?>
    </section>
  <?php endforeach; ?>
</div>
<?php render_footer();
