<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$from = parse_date($_GET['from'] ?? null) ?? new DateTimeImmutable('today');
$span = (int)($_GET['days'] ?? 14);
if (!in_array($span, [7, 14, 30], true)) $span = 14;
$to = $from->modify('+' . ($span - 1) . ' days');

$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$catFilter = (int)($_GET['cat'] ?? 0);

$occs = array_filter(occurrences_between($uid, $from, $to), function ($o) use ($q, $catFilter) {
    if ($catFilter && (int)$o['category_id'] !== $catFilter) return false;
    if ($q !== '') {
        $hay = mb_strtolower($o['title'] . ' ' . $o['location'] . ' ' . $o['notes']);
        if (!str_contains($hay, $q)) return false;
    }
    return true;
});
// Regroupe par jour de début (un créneau commencé la veille apparaît au premier jour affiché)
$groups = [];
foreach ($occs as $o) {
    $k = max($o['start_dt']->format('Y-m-d'), $from->format('Y-m-d'));
    $groups[$k][] = $o;
}
ksort($groups);
// Export CSV de la liste filtrée (s'ouvre dans Excel)
if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="creneaux-' . $from->format('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM pour qu'Excel lise bien les accents
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Début', 'Fin', 'Titre', 'Catégorie', 'Lieu', 'Notes'], ';', '"', '');
    foreach ($groups as $list) {
        foreach ($list as $o) {
            fputcsv($out, [
                $o['start_dt']->format('d/m/Y'), $o['start_dt']->format('H:i'),
                $o['end_dt']->format('d/m/Y') === $o['start_dt']->format('d/m/Y') ? $o['end_dt']->format('H:i') : $o['end_dt']->format('d/m/Y H:i'),
                $o['title'], $o['category_name'] ?? '', $o['location'] ?? '', $o['notes'] ?? '',
            ], ';', '"', '');
        }
    }
    fclose($out);
    exit;
}

$categories = get_categories($uid);
$taskCounts = open_task_counts($uid);
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$keep = 'days=' . $span . ($q !== '' ? '&amp;q=' . urlencode($q) : '') . ($catFilter ? '&amp;cat=' . $catFilter : '');

render_header('Liste', $user, 'list');
?>
<div class="toolbar">
  <div class="toolbar-left">
    <a class="btn" href="?from=<?= $from->modify("-$span days")->format('Y-m-d') ?>&amp;<?= $keep ?>">‹</a>
    <a class="btn" href="<?= url('list') ?>?<?= $keep ?>">Aujourd'hui</a>
    <a class="btn" href="?from=<?= $from->modify("+$span days")->format('Y-m-d') ?>&amp;<?= $keep ?>">›</a>
    <h1 class="view-title"><?= e(date_fr($from, false)) ?> → <?= e(date_fr($to, false)) ?></h1>
  </div>
  <div class="toolbar-right">
    <?= view_switch('list', $from) ?>
    <a class="btn" href="?from=<?= e($from->format('Y-m-d')) ?>&amp;<?= $keep ?>&amp;format=csv">Exporter (CSV)</a>
  </div>
</div>
<form method="get" class="filters">
  <input type="hidden" name="from" value="<?= e($from->format('Y-m-d')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Rechercher...">
  <select name="cat" aria-label="Catégorie">
    <option value="0">Toutes catégories</option>
    <?php foreach ($categories as $c): ?>
      <option value="<?= (int)$c['id'] ?>" <?= $catFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="days" aria-label="Nombre de jours">
    <?php foreach ([7, 14, 30] as $n): ?>
      <option value="<?= $n ?>" <?= $span === $n ? 'selected' : '' ?>><?= $n ?> jours</option>
    <?php endforeach; ?>
  </select>
  <button class="btn" type="submit">Filtrer</button>
</form>

<?php foreach ($groups as $date => $list): ?>
  <section class="agenda-day list-day <?= $date === $today ? 'is-today' : '' ?>">
    <header><h2><a href="<?= url('day') ?>?date=<?= e($date) ?>"><?= e(date_fr(new DateTimeImmutable($date))) ?></a></h2></header>
    <?php render_agenda_items($list, $taskCounts); ?>
  </section>
<?php endforeach; ?>

<?php if (!$groups): ?>
  <div class="empty card">
    <p>Aucun créneau sur cette période.</p>
    <a class="btn btn-primary" href="<?= url('event') ?>?date=<?= e($from->format('Y-m-d')) ?>">+ Ajouter un créneau</a>
  </div>
<?php endif; ?>
<?php render_footer();
