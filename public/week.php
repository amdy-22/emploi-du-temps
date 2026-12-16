<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$ref = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$monday = monday_of($ref);
$sunday = $monday->modify('+6 days');
$today = (new DateTimeImmutable('today'))->format('Y-m-d');

$occ = occurrences_between($uid, $monday, $sunday);

// Plage horaire affichée : préférences de l'utilisateur, élargie si un créneau déborde
$startH = (int)$user['week_start_hour'];
$endH = (int)$user['week_end_hour'];
foreach ($occ as $list) {
    foreach ($list as $ev) {
        $startH = min($startH, intdiv(minutes($ev['start_time']), 60));
        $endH = max($endH, (int)ceil(minutes($ev['end_time']) / 60));
    }
}
$endH = min(24, max($endH, $startH + 1));
$hourPx = 56;
$gridHeight = ($endH - $startH) * $hourPx;

$days = [];
for ($i = 0; $i < 7; $i++) {
    $d = $monday->modify("+$i days");
    $days[] = $d;
}

$title = $monday->format('n') === $sunday->format('n')
    ? 'Du ' . (int)$monday->format('j') . ' au ' . (int)$sunday->format('j') . ' ' . MOIS[(int)$sunday->format('n')] . ' ' . $sunday->format('Y')
    : 'Du ' . (int)$monday->format('j') . ' ' . MOIS[(int)$monday->format('n')] . ' au ' . date_fr($sunday, false);

// Totaux de la semaine par catégorie
$totals = [];
$totalMin = 0;
foreach ($occ as $list) {
    foreach ($list as $ev) {
        $m = minutes($ev['end_time']) - minutes($ev['start_time']);
        $k = $ev['category_name'] ?? 'Sans catégorie';
        $totals[$k] ??= ['min' => 0, 'color' => $ev['color']];
        $totals[$k]['min'] += $m;
        $totalMin += $m;
    }
}
uasort($totals, fn($a, $b) => $b['min'] <=> $a['min']);

function fmt_duration(int $m): string
{
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $h . 'h' . ($r ? str_pad((string)$r, 2, '0', STR_PAD_LEFT) : '');
}

render_header('Semaine', $user);
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?date=<?= $monday->modify('-7 days')->format('Y-m-d') ?>" aria-label="Semaine précédente">‹</a>
    <a class="btn" href="week.php">Aujourd'hui</a>
    <a class="btn" href="?date=<?= $monday->modify('+7 days')->format('Y-m-d') ?>" aria-label="Semaine suivante">›</a>
    <h1 class="week-title"><?= e($title) ?></h1>
  </div>
  <div class="toolbar-right">
    <form method="get" class="inline">
      <input type="date" name="date" value="<?= e($ref->format('Y-m-d')) ?>" onchange="this.form.submit()" aria-label="Aller à la date">
    </form>
    <a class="btn btn-primary" href="event.php?date=<?= e($ref->format('Y-m-d')) ?>">+ Nouveau créneau</a>
  </div>
</div>

<?php if ($totals): ?>
<div class="summary">
  <span class="summary-total"><?= fmt_duration($totalMin) ?> planifiées</span>
  <?php foreach ($totals as $name => $t): ?>
    <span class="chip"><i style="background:<?= e($t['color']) ?>"></i><?= e($name) ?> · <?= fmt_duration($t['min']) ?></span>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Grille semaine (écrans larges) -->
<div class="week" style="--hour: <?= $hourPx ?>px" data-start-hour="<?= $startH ?>" data-today="<?= e($today) ?>">
  <div class="week-head">
    <div class="corner"></div>
    <?php foreach ($days as $d): $k = $d->format('Y-m-d'); ?>
      <div class="day-head <?= $k === $today ? 'is-today' : '' ?>">
        <span><?= JOURS_COURTS[(int)$d->format('N')] ?></span>
        <strong><?= (int)$d->format('j') ?></strong>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="week-body" style="height: <?= $gridHeight ?>px">
    <div class="hours">
      <?php for ($h = $startH; $h < $endH; $h++): ?>
        <div class="hour-label" style="top: <?= ($h - $startH) * $hourPx ?>px"><?= str_pad((string)$h, 2, '0', STR_PAD_LEFT) ?>:00</div>
      <?php endfor; ?>
    </div>
    <?php foreach ($days as $d): $k = $d->format('Y-m-d'); ?>
      <div class="day-col <?= $k === $today ? 'is-today' : '' ?>" data-date="<?= e($k) ?>">
        <?php for ($h = $startH; $h < $endH; $h++): ?>
          <a class="slot" style="top: <?= ($h - $startH) * $hourPx ?>px"
             href="event.php?date=<?= e($k) ?>&amp;start=<?= str_pad((string)$h, 2, '0', STR_PAD_LEFT) ?>:00"
             title="Ajouter un créneau le <?= e(date_fr($d)) ?> à <?= $h ?>h" aria-label="Ajouter à <?= $h ?>h"></a>
        <?php endfor; ?>
        <?php foreach (layout_day($occ[$k] ?? []) as $ev):
            $top = (minutes($ev['start_time']) - $startH * 60) / 60 * $hourPx;
            $height = max(22, (minutes($ev['end_time']) - minutes($ev['start_time'])) / 60 * $hourPx - 2);
            $w = 100 / $ev['lanes'];
            $short = $height < 44;
        ?>
          <a class="event <?= $short ? 'is-short' : '' ?>"
             href="event.php?id=<?= (int)$ev['id'] ?>&amp;occ=<?= e($ev['occ_date']) ?>"
             style="top: <?= $top ?>px; height: <?= $height ?>px; left: calc(<?= $ev['lane'] * $w ?>% + 2px); width: calc(<?= $w ?>% - 4px); background: <?= e($ev['color']) ?>; color: <?= text_on($ev['color']) ?>">
            <span class="ev-time"><?= hm($ev['start_time']) ?>–<?= hm($ev['end_time']) ?><?= $ev['recurrence'] === 'weekly' ? ' ↻' : '' ?></span>
            <span class="ev-title"><?= e($ev['title']) ?></span>
            <?php if ($ev['location'] && !$short): ?><span class="ev-loc"><?= e($ev['location']) ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Vue agenda (mobile) -->
<div class="agenda">
  <?php foreach ($days as $d): $k = $d->format('Y-m-d'); $list = $occ[$k] ?? []; ?>
    <section class="agenda-day <?= $k === $today ? 'is-today' : '' ?>">
      <header>
        <h2><?= e(date_fr($d)) ?></h2>
        <a href="event.php?date=<?= e($k) ?>" class="btn btn-small">+</a>
      </header>
      <?php if (!$list): ?>
        <p class="muted small">Rien de prévu.</p>
      <?php endif; ?>
      <?php foreach ($list as $ev): ?>
        <a class="agenda-item" href="event.php?id=<?= (int)$ev['id'] ?>&amp;occ=<?= e($ev['occ_date']) ?>" style="border-left-color: <?= e($ev['color']) ?>">
          <span class="agenda-time"><?= hm($ev['start_time']) ?> – <?= hm($ev['end_time']) ?></span>
          <span class="agenda-title"><?= e($ev['title']) ?><?= $ev['recurrence'] === 'weekly' ? ' <small>↻</small>' : '' ?></span>
          <?php if ($ev['location']): ?><span class="agenda-loc"><?= e($ev['location']) ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php render_footer();
