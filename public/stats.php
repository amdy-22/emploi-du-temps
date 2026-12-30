<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$ref = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])
    ? new DateTimeImmutable($_GET['month'] . '-01')
    : new DateTimeImmutable('first day of this month');
$first = $ref->setTime(0, 0);
$last = $first->modify('last day of this month');
$thisMonday = monday_of(new DateTimeImmutable('today'));
$weeksBack = 8;
$from = min($first, $thisMonday->modify('-' . ($weeksBack - 1) . ' weeks'));
$to = max($last, $thisMonday->modify('+6 days'));

$occs = occurrences_between($uid, $from, $to);

/** Minutes par catégorie entre deux instants (les créneaux à cheval sont coupés). */
function minutes_by_category(array $occs, DateTimeImmutable $start, DateTimeImmutable $end): array
{
    $out = [];
    foreach ($occs as $o) {
        $s = max($o['start_dt'], $start);
        $e = min($o['end_dt'], $end);
        $m = (int)(($e->getTimestamp() - $s->getTimestamp()) / 60);
        if ($m <= 0) continue;
        $k = $o['category_name'] ?? 'Sans catégorie';
        $out[$k] ??= ['min' => 0, 'color' => $o['color']];
        $out[$k]['min'] += $m;
    }
    uasort($out, fn($a, $b) => $b['min'] <=> $a['min']);
    return $out;
}

$monthCats = minutes_by_category($occs, $first, $last->modify('+1 day'));
$monthTotal = array_sum(array_column($monthCats, 'min'));
$maxCat = max([1, ...array_column($monthCats, 'min')]);

// 8 dernières semaines
$weeks = [];
$colors = [];
for ($i = $weeksBack - 1; $i >= 0; $i--) {
    $mon = $thisMonday->modify("-$i weeks");
    $cats = minutes_by_category($occs, $mon, $mon->modify('+7 days'));
    foreach ($cats as $k => $c) $colors[$k] = $c['color'];
    $weeks[] = ['monday' => $mon, 'cats' => $cats, 'total' => array_sum(array_column($cats, 'min'))];
}
$maxWeek = max([1, ...array_column($weeks, 'total')]);

// Cette semaine vs la précédente
$cur = $weeks[$weeksBack - 1]['cats'];
$prev = $weeks[$weeksBack - 2]['cats'];
$allCats = array_unique([...array_keys($cur), ...array_keys($prev)]);

// Charge par jour de la semaine sur le mois
$byWeekday = array_fill(1, 7, 0);
foreach (occurrences_by_day($occs, $first, $last) as $date => $segs) {
    foreach ($segs as $s) $byWeekday[(int)(new DateTimeImmutable($date))->format('N')] += $s['seg_end'] - $s['seg_start'];
}
$maxWd = max(1, ...$byWeekday);

render_header('Statistiques', $user, 'stats');
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?month=<?= $first->modify('-1 month')->format('Y-m') ?>">‹</a>
    <a class="btn" href="<?= url('stats') ?>">Ce mois-ci</a>
    <a class="btn" href="?month=<?= $first->modify('+1 month')->format('Y-m') ?>">›</a>
    <h1 class="view-title">Statistiques · <?= e(MOIS[(int)$first->format('n')] . ' ' . $first->format('Y')) ?></h1>
  </div>
</div>

<div class="stat-cards">
  <div class="card stat"><span class="muted small">Planifié ce mois</span><strong><?= fmt_duration($monthTotal) ?></strong></div>
  <div class="card stat"><span class="muted small">Cette semaine</span><strong><?= fmt_duration($weeks[$weeksBack - 1]['total']) ?></strong></div>
  <div class="card stat"><span class="muted small">Semaine dernière</span><strong><?= fmt_duration($weeks[$weeksBack - 2]['total']) ?></strong></div>
  <div class="card stat"><span class="muted small">Moyenne / semaine (8 sem.)</span><strong><?= fmt_duration((int)round(array_sum(array_column($weeks, 'total')) / $weeksBack)) ?></strong></div>
</div>

<div class="stats-grid">
  <section class="card">
    <h2>Heures par catégorie (mois)</h2>
    <?php if (!$monthCats): ?><p class="muted">Aucun créneau ce mois-ci.</p><?php endif; ?>
    <?php foreach ($monthCats as $name => $c): ?>
      <div class="hbar">
        <span class="hbar-label"><?= e($name) ?></span>
        <span class="hbar-track"><span class="hbar-fill" style="width: <?= round($c['min'] / $maxCat * 100, 1) ?>%; background: <?= e($c['color']) ?>"></span></span>
        <span class="hbar-value"><?= fmt_duration($c['min']) ?> <small class="muted"><?= $monthTotal ? round($c['min'] / $monthTotal * 100) : 0 ?> %</small></span>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="card">
    <h2>Cette semaine vs la précédente</h2>
    <?php if (!$allCats): ?><p class="muted">Pas encore de données.</p><?php else: ?>
    <table class="table">
      <thead><tr><th>Catégorie</th><th>Sem. dernière</th><th>Cette sem.</th><th>Écart</th></tr></thead>
      <tbody>
      <?php foreach ($allCats as $k):
          $a = $prev[$k]['min'] ?? 0; $b = $cur[$k]['min'] ?? 0; $d = $b - $a; ?>
        <tr>
          <td><i class="dot" style="background: <?= e($colors[$k] ?? '#64748b') ?>"></i><?= e($k) ?></td>
          <td><?= fmt_duration($a) ?></td>
          <td><?= fmt_duration($b) ?></td>
          <td class="<?= $d > 0 ? 'up' : ($d < 0 ? 'down' : '') ?>"><?= $d === 0 ? '=' : ($d > 0 ? '+' : '−') . fmt_duration(abs($d)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="card span-all">
    <h2>8 dernières semaines</h2>
    <div class="vbars">
      <?php foreach ($weeks as $w): ?>
        <div class="vbar" title="<?= e('Semaine du ' . date_short($w['monday']) . ' : ' . fmt_duration($w['total'])) ?>">
          <span class="vbar-value small"><?= $w['total'] ? fmt_duration($w['total']) : '' ?></span>
          <span class="vbar-stack" style="height: <?= round($w['total'] / $maxWeek * 100, 1) ?>%">
            <?php foreach (array_reverse($w['cats'], true) as $k => $c): ?>
              <span style="flex: <?= $c['min'] ?>; background: <?= e($c['color']) ?>" title="<?= e($k . ' : ' . fmt_duration($c['min'])) ?>"></span>
            <?php endforeach; ?>
          </span>
          <span class="vbar-label small"><?= (int)$w['monday']->format('j') ?>/<?= $w['monday']->format('m') ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="legend">
      <?php foreach ($colors as $k => $c): ?><span class="chip"><i style="background: <?= e($c) ?>"></i><?= e($k) ?></span><?php endforeach; ?>
    </div>
  </section>

  <section class="card span-all">
    <h2>Charge par jour de la semaine (mois)</h2>
    <div class="vbars vbars-small">
      <?php foreach ($byWeekday as $n => $m): ?>
        <div class="vbar">
          <span class="vbar-value small"><?= $m ? fmt_duration($m) : '' ?></span>
          <span class="vbar-stack" style="height: <?= round($m / $maxWd * 100, 1) ?>%"><span style="flex: 1; background: var(--primary)"></span></span>
          <span class="vbar-label small"><?= JOURS_COURTS[$n] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<?php render_footer();
