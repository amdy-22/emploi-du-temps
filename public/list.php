<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$from = parse_date($_GET['from'] ?? null) ?? new DateTimeImmutable('today');
$span = (int)($_GET['days'] ?? 14);
if (!in_array($span, [7, 14, 30], true)) $span = 14;
$to = $from->modify('+' . ($span - 1) . ' days');

$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$catFilter = (int)($_GET['cat'] ?? 0);

$occ = occurrences_between($uid, $from, $to);
ksort($occ);
$categories = get_categories($uid);
$today = (new DateTimeImmutable('today'))->format('Y-m-d');

render_header('Liste', $user);
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?from=<?= $from->modify("-$span days")->format('Y-m-d') ?>&amp;days=<?= $span ?>">‹</a>
    <a class="btn" href="list.php?days=<?= $span ?>">Aujourd'hui</a>
    <a class="btn" href="?from=<?= $from->modify("+$span days")->format('Y-m-d') ?>&amp;days=<?= $span ?>">›</a>
    <h1 class="week-title"><?= e(date_fr($from, false)) ?> → <?= e(date_fr($to, false)) ?></h1>
  </div>
  <form method="get" class="filters">
    <input type="hidden" name="from" value="<?= e($from->format('Y-m-d')) ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Rechercher...">
    <select name="cat">
      <option value="0">Toutes catégories</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $catFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="days">
      <?php foreach ([7, 14, 30] as $n): ?>
        <option value="<?= $n ?>" <?= $span === $n ? 'selected' : '' ?>><?= $n ?> jours</option>
      <?php endforeach; ?>
    </select>
    <button class="btn" type="submit">Filtrer</button>
  </form>
</div>

<?php
$shown = 0;
foreach ($occ as $date => $list):
    $list = array_filter($list, function ($ev) use ($q, $catFilter) {
        if ($catFilter && (int)$ev['category_id'] !== $catFilter) return false;
        if ($q !== '') {
            $hay = mb_strtolower($ev['title'] . ' ' . $ev['location'] . ' ' . $ev['notes']);
            if (!str_contains($hay, $q)) return false;
        }
        return true;
    });
    if (!$list) continue;
    $shown += count($list);
?>
  <section class="agenda-day list-day <?= $date === $today ? 'is-today' : '' ?>">
    <header><h2><?= e(date_fr(new DateTimeImmutable($date))) ?></h2></header>
    <?php foreach ($list as $ev): ?>
      <a class="agenda-item" href="event.php?id=<?= (int)$ev['id'] ?>&amp;occ=<?= e($ev['occ_date']) ?>" style="border-left-color: <?= e($ev['color']) ?>">
        <span class="agenda-time"><?= hm($ev['start_time']) ?> – <?= hm($ev['end_time']) ?></span>
        <span class="agenda-title"><?= e($ev['title']) ?><?= $ev['recurrence'] === 'weekly' ? ' <small>↻</small>' : '' ?></span>
        <span class="agenda-loc"><?= e(implode(' · ', array_filter([$ev['category_name'], $ev['location']]))) ?></span>
      </a>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>

<?php if (!$shown): ?>
  <div class="empty card">
    <p>Aucun créneau sur cette période.</p>
    <a class="btn btn-primary" href="event.php?date=<?= e($from->format('Y-m-d')) ?>">+ Ajouter un créneau</a>
  </div>
<?php endif; ?>
<?php render_footer();
