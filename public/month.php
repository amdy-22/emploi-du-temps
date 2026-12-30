<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$ref = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$first = $ref->modify('first day of this month')->setTime(0, 0);
$last = $ref->modify('last day of this month')->setTime(0, 0);
$gridStart = monday_of($first);
$gridEnd = monday_of($last)->modify('+6 days');
$today = (new DateTimeImmutable('today'))->format('Y-m-d');

$occs = occurrences_between($uid, $gridStart, $gridEnd);
$byDay = occurrences_by_day($occs, $gridStart, $gridEnd);
$monthOccs = array_filter($occs, fn($o) => $o['end_dt'] > $first && $o['start_dt'] < $last->modify('+1 day'));

$title = ucfirst(MOIS[(int)$first->format('n')]) . ' ' . $first->format('Y');
const MAX_PER_CELL = 3;

render_header($title, $user, 'month');
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?date=<?= $first->modify('-1 month')->format('Y-m-d') ?>" aria-label="Mois précédent">‹</a>
    <a class="btn" href="<?= url('month') ?>">Aujourd'hui</a>
    <a class="btn" href="?date=<?= $first->modify('+1 month')->format('Y-m-d') ?>" aria-label="Mois suivant">›</a>
    <h1 class="view-title"><?= e($title) ?></h1>
  </div>
  <div class="toolbar-right">
    <?= view_switch('month', $ref) ?>
    <button type="button" class="btn" data-print>Imprimer / PDF</button>
    <a class="btn btn-primary" href="<?= url('event') ?>?date=<?= e($ref->format('Y-m-d')) ?>">+ Nouveau</a>
  </div>
</div>
<p class="print-only print-title"><?= e($user['name']) ?> · <?= e($title) ?></p>

<?php render_summary($monthOccs, $first, $last); ?>

<div class="month">
  <?php foreach (JOURS_COURTS as $label): ?>
    <div class="month-head"><?= $label ?></div>
  <?php endforeach; ?>
  <?php for ($d = $gridStart; $d <= $gridEnd; $d = $d->modify('+1 day')):
      $k = $d->format('Y-m-d');
      $segs = $byDay[$k] ?? [];
      $out = $d->format('n') !== $first->format('n'); ?>
    <div class="month-cell <?= $out ? 'is-out' : '' ?> <?= $k === $today ? 'is-today' : '' ?>">
      <div class="month-cell-head">
        <a class="month-day" href="<?= url('day') ?>?date=<?= e($k) ?>"><?= (int)$d->format('j') ?></a>
        <a class="month-add" href="<?= url('event') ?>?date=<?= e($k) ?>" aria-label="Ajouter le <?= e(date_fr($d)) ?>">+</a>
      </div>
      <?php foreach (array_slice($segs, 0, MAX_PER_CELL) as $s): ?>
        <a class="month-ev" href="<?= url('event') ?>?id=<?= (int)$s['id'] ?>&amp;occ=<?= e($s['occ_date']) ?>" title="<?= e(occ_time_label($s) . ' ' . $s['title']) ?>">
          <i style="background: <?= e($s['color']) ?>"></i>
          <span class="month-ev-time"><?= $s['cont_before'] ? '…' : e($s['start_dt']->format('H:i')) ?></span>
          <span class="month-ev-title"><?= e($s['title']) ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (count($segs) > MAX_PER_CELL): ?>
        <a class="month-more" href="<?= url('day') ?>?date=<?= e($k) ?>">+ <?= count($segs) - MAX_PER_CELL ?> autre<?= count($segs) - MAX_PER_CELL > 1 ? 's' : '' ?></a>
      <?php endif; ?>
    </div>
  <?php endfor; ?>
</div>
<?php render_footer();
