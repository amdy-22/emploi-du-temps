<?php
declare(strict_types=1);

const HOUR_PX = 56;

function render_header(string $title, ?array $user = null, string $active = ''): void
{
    $flashes = take_flashes();
    $agenda = in_array($active, ['agenda', 'day', 'week', 'month', 'list'], true);
    $GLOBALS['layout'] = ['active' => $active, 'agenda' => $agenda];
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php if (defined('BASE_HREF')): ?>  <base href="<?= e(BASE_HREF) ?>">
<?php endif; ?>  <title><?= e($title) ?> · <?= e(app_name()) ?></title>
  <script src="<?= e(asset('assets/theme.js')) ?>"></script>
  <link rel="stylesheet" href="<?= e(asset('assets/style.css')) ?>">
  <link rel="manifest" href="manifest.webmanifest">
  <meta name="theme-color" content="#4f46e5">
  <link rel="icon" href="assets/icons/icon-192.png">
  <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
</head>
<body class="<?= $user ? 'is-app has-tabbar' : 'is-guest' ?>" data-csrf="<?= e(csrf_token()) ?>" data-ajax="<?= e(url('ajax')) ?>">
  <div class="offline-banner" hidden>Hors ligne : vous consultez la dernière version enregistrée.</div>
<?php if ($user): ?>
  <?php $overdue = overdue_task_count((int)$user['id']); ?>
  <header class="topbar">
    <a class="brand" href="<?= url('week') ?>"><span class="brand-dot"></span><?= e(app_name()) ?></a>
    <div class="topbar-actions">
      <button type="button" class="link theme-toggle" title="Mode clair / sombre" aria-label="Changer de thème"></button>
      <button type="button" class="menu-toggle" aria-expanded="false" aria-controls="main-nav" aria-label="Ouvrir le menu">
        <span></span><span></span><span></span>
        <?php if ($overdue): ?><i class="menu-dot" title="<?= $overdue ?> tâche(s) en retard"></i><?php endif; ?>
      </button>
    </div>
    <nav class="nav" id="main-nav" aria-label="Menu principal">
      <a href="<?= url('week') ?>" class="<?= $agenda ? 'active' : '' ?>">Agenda</a>
      <a href="<?= url('tasks') ?>" class="<?= $active === 'tasks' ? 'active' : '' ?>">Tâches<?php if ($overdue): ?> <span class="badge badge-danger" title="<?= $overdue ?> tâche(s) en retard"><?= $overdue ?></span><?php endif; ?></a>
      <a href="<?= url('stats') ?>" class="<?= $active === 'stats' ? 'active' : '' ?>">Statistiques</a>
      <a href="<?= url('import') ?>" class="<?= $active === 'import' ? 'active' : '' ?>">Importer</a>
      <a href="<?= url('categories') ?>" class="<?= $active === 'categories' ? 'active' : '' ?>">Catégories</a>
      <a href="<?= url('account') ?>" class="<?= $active === 'account' ? 'active' : '' ?>">Compte</a>
      <?php if (!empty($user['is_admin'])): ?>
        <a href="<?= url('admin') ?>" class="<?= $active === 'admin' ? 'active' : '' ?>">Admin</a>
      <?php endif; ?>
      <button type="button" class="link theme-toggle" title="Mode clair / sombre" aria-label="Changer de thème"></button>
      <form method="post" action="<?= url('logout') ?>" class="inline nav-logout">
        <?= csrf_field() ?>
        <button type="submit" class="link">Déconnexion</button>
      </form>
    </nav>
  </header>
<?php endif; ?>
  <main class="<?= $user ? 'container' : 'auth-wrap' ?>">
<?php foreach ($flashes as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
<?php
}

function render_footer(): void
{
    $source = (string)config('app.source_url', '');
    $user = current_user();
    ?>
<?php if ($user && !empty($GLOBALS['layout']['agenda'])): ?>
<?php $fabDate = parse_date($_GET['date'] ?? null)?->format('Y-m-d') ?? date('Y-m-d'); ?>
    <a class="fab" href="<?= url('event') ?>?date=<?= e($fabDate) ?>" aria-label="Nouveau créneau"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></a>
<?php endif; ?>
  </main>
<?php if ($user) render_tabbar($user); ?>
  <footer class="site-footer">
    <div class="site-footer-inner">
      <span>© <?= date('Y') ?> <?= e(app_name()) ?> · Licence MIT</span>
      <nav class="site-footer-links" aria-label="Liens du pied de page">
        <?php if (current_user()): ?>
          <a href="<?= url('week') ?>">Agenda</a>
          <a href="<?= url('tasks') ?>">Tâches</a>
          <a href="<?= url('account') ?>">Compte</a>
          <span class="kbd-hint-footer" title="Raccourcis clavier">← → semaine · T aujourd'hui</span>
        <?php else: ?>
          <a href="<?= url('login') ?>">Connexion</a>
          <a href="<?= url('register') ?>">Créer un compte</a>
        <?php endif; ?>
        <a href="<?= url('donnees') ?>">Vos données</a>
        <?php if ($source !== ''): ?>
          <a href="<?= e($source) ?>" target="_blank" rel="noopener">Code source</a>
        <?php endif; ?>
      </nav>
    </div>
  </footer>
  <div class="modal" id="scope-modal" hidden>
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="scope-title">
      <h2 id="scope-title">Créneau récurrent</h2>
      <p class="muted">Appliquer ce déplacement à :</p>
      <div class="modal-actions">
        <button type="button" class="btn btn-primary" data-scope="occurrence">Cette occurrence seulement</button>
        <button type="button" class="btn" data-scope="series">Toute la série</button>
        <button type="button" class="btn" data-scope="">Annuler</button>
      </div>
    </div>
  </div>
  <div class="modal" id="confirm-modal" hidden>
    <div class="modal-box confirm-box" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-text">
      <h2 id="confirm-title">Confirmation</h2>
      <p id="confirm-text"></p>
      <div class="confirm-actions">
        <button type="button" class="btn" data-confirm-no>Annuler</button>
        <button type="button" class="btn btn-primary" data-confirm-yes>Confirmer</button>
      </div>
    </div>
  </div>
  <div class="toast" id="toast" hidden></div>
  <script src="<?= e(asset('assets/app.js')) ?>"></script>
</body>
</html>
<?php
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
}

/** Onglets Jour / Semaine / Mois / Liste. */
function view_switch(string $active, DateTimeImmutable $date): string
{
    $d = e($date->format('Y-m-d'));
    $tabs = ['day' => 'Jour', 'week' => 'Semaine', 'month' => 'Mois', 'list' => 'Liste'];
    $html = '<nav class="segmented" aria-label="Affichage">';
    foreach ($tabs as $k => $label) {
        $param = $k === 'list' ? 'from' : 'date';
        $html .= '<a href="' . url($k) . '?' . $param . '=' . $d . '"'
            . ($k === $active ? ' class="on" aria-current="page"' : '') . '>' . $label . '</a>';
    }
    return $html . '</nav>';
}

/** Plage horaire à afficher : préférences de l'utilisateur, élargie si un créneau déborde. */
function grid_hours(array $user, array $byDay): array
{
    $startH = (int)$user['week_start_hour'];
    $endH = (int)$user['week_end_hour'];
    foreach ($byDay as $segs) {
        foreach ($segs as $s) {
            // La suite d'un créneau de nuit (0h-6h) n'oblige pas à afficher la nuit entière :
            // elle est montrée en haut de la colonne avec la mention "(suite)".
            if (!$s['cont_before']) $startH = min($startH, intdiv($s['seg_start'], 60));
            $endH = $s['cont_after']
                ? max($endH, min(24, intdiv($s['seg_start'], 60) + 2))
                : max($endH, (int)ceil($s['seg_end'] / 60));
        }
    }
    return [$startH, min(24, max($endH, $startH + 1))];
}

/**
 * Grille horaire (vue semaine ou jour).
 * @param DateTimeImmutable[] $days
 */
function render_time_grid(array $days, array $byDay, array $user, array $taskCounts): void
{
    [$startH, $endH] = grid_hours($user, $byDay);
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $cols = count($days);
    // Zoom d'impression pour que la grille tienne sur une page A4 paysage (~620 px utiles)
    $printZoom = round(min(1, 620 / (($endH - $startH) * HOUR_PX + 60)), 3);
    ?>
<div class="grid <?= $cols === 1 ? 'grid-day' : '' ?>" style="--hour: <?= HOUR_PX ?>px; --cols: <?= $cols ?>; --print-zoom: <?= $printZoom ?>"
     data-start-hour="<?= $startH ?>" data-end-hour="<?= $endH ?>">
  <div class="grid-head">
    <div class="corner"></div>
    <?php foreach ($days as $d): $k = $d->format('Y-m-d'); ?>
      <a class="day-head <?= $k === $today ? 'is-today' : '' ?>" href="<?= url('day') ?>?date=<?= e($k) ?>">
        <span><?= JOURS_COURTS[(int)$d->format('N')] ?></span>
        <strong><?= (int)$d->format('j') ?></strong>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="grid-body" style="height: <?= ($endH - $startH) * HOUR_PX ?>px">
    <div class="hours">
      <?php for ($h = $startH; $h < $endH; $h++): ?>
        <div class="hour-label" style="top: <?= ($h - $startH) * HOUR_PX ?>px"><?= sprintf('%02d:00', $h) ?></div>
      <?php endfor; ?>
    </div>
    <?php foreach ($days as $d): $k = $d->format('Y-m-d'); ?>
      <div class="day-col <?= $k === $today ? 'is-today' : '' ?>" data-date="<?= e($k) ?>">
        <?php for ($h = $startH; $h < $endH; $h++): ?>
          <a class="slot" style="top: <?= ($h - $startH) * HOUR_PX ?>px"
             href="<?= url('event') ?>?date=<?= e($k) ?>&amp;start=<?= sprintf('%02d:00', $h) ?>"
             title="Ajouter un créneau le <?= e(date_fr($d)) ?> à <?= $h ?>h" aria-label="Ajouter à <?= $h ?>h"></a>
        <?php endfor; ?>
        <?php
            // Trop de créneaux côte à côte : 3 colonnes au plus en semaine, 6 en vue Jour, puis « +N »
            [$segs, $moreBadges] = collapse_lanes(layout_day($byDay[$k] ?? []), $cols === 1 ? 6 : 3);
            foreach ($moreBadges as $b):
                $bs = max($b['seg_start'], $startH * 60);
                $be = max($bs + 30, min($b['seg_end'], $endH * 60));
                $bw = 100 / $b['lanes']; ?>
          <a class="ev-more" href="<?= url('day') ?>?date=<?= e($k) ?>"
             style="top: <?= ($bs - $startH * 60) / 60 * HOUR_PX ?>px; height: <?= max(22, ($be - $bs) / 60 * HOUR_PX - 2) ?>px; left: calc(<?= $b['lane'] * $bw ?>% + 2px); width: calc(<?= $bw ?>% - 4px)"
             title="<?= $b['count'] ?> autre(s) créneau(x) à cette heure : ouvrir la journée">+<?= $b['count'] ?></a>
        <?php endforeach; ?>
        <?php foreach ($segs as $s):
            // Partie visible du segment dans la plage affichée
            $vs = max($s['seg_start'], $startH * 60);
            $ve = min($s['seg_end'], $endH * 60);
            if ($ve <= $vs) {
                if ($s['cont_before']) { $vs = $startH * 60; $ve = $vs + 30; }
                else { $ve = $endH * 60; $vs = $ve - 30; }
            }
            $top = ($vs - $startH * 60) / 60 * HOUR_PX;
            $height = max(22, ($ve - $vs) / 60 * HOUR_PX - 2);
            $w = 100 / $s['lanes'];
            $short = $height < 44;
            $drag = !$s['cont_before'] && !$s['cont_after'];
            $tasks = task_count_for($taskCounts, $s);
            $label = $s['cont_before'] ? '(suite) jusqu\'à ' . $s['end_dt']->format('H:i')
                : ($s['cont_after'] ? $s['start_dt']->format('H:i') . ' → ' . date_short($s['end_dt']) . ' ' . $s['end_dt']->format('H:i')
                : $s['start_dt']->format('H:i') . '–' . $s['end_dt']->format('H:i'));
        ?>
          <a class="event <?= $short ? 'is-short' : '' ?> <?= $drag ? 'is-draggable' : '' ?> <?= $s['cont_before'] ? 'cont-before' : '' ?> <?= $s['cont_after'] ? 'cont-after' : '' ?>"
             href="<?= url('event') ?>?id=<?= (int)$s['id'] ?>&amp;occ=<?= e($s['occ_date']) ?>" draggable="false"
             data-id="<?= (int)$s['id'] ?>" data-occ="<?= e($s['occ_date']) ?>"
             data-recurring="<?= $s['recurrence'] === 'weekly' ? '1' : '0' ?>"
             data-start="<?= $s['seg_start'] ?>" data-end="<?= $s['seg_end'] ?>"
             style="top: <?= $top ?>px; height: <?= $height ?>px; left: calc(<?= $s['lane'] * $w ?>% + 2px); width: calc(<?= $w ?>% - 4px); background: <?= e($s['color']) ?>; color: <?= text_on($s['color']) ?>">
            <span class="ev-time"><?= e($label) ?><?= $s['recurrence'] === 'weekly' ? ' ↻' : '' ?><?= $s['parent_id'] ? ' ✎' : '' ?><?= $s['reminder_minutes'] !== null ? ' 🔔' : '' ?></span>
            <span class="ev-title"><?= e($s['title']) ?><?= $tasks ? ' <b class="ev-tasks">☑ ' . $tasks . '</b>' : '' ?></span>
            <?php if ($s['location'] && !$short): ?><span class="ev-loc"><?= e($s['location']) ?></span><?php endif; ?>
            <?php if ($drag): ?><span class="ev-resize" aria-hidden="true"></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php
}

/** Liste d'occurrences façon agenda (mobile, vue liste, vue jour). */
function render_agenda_items(array $occs, array $taskCounts): void
{
    foreach ($occs as $o):
        $tasks = task_count_for($taskCounts, $o); ?>
      <a class="agenda-item" href="<?= url('event') ?>?id=<?= (int)$o['id'] ?>&amp;occ=<?= e($o['occ_date']) ?>" style="border-left-color: <?= e($o['color']) ?>">
        <span class="agenda-time"><?= e(occ_time_label($o)) ?></span>
        <span class="agenda-title"><?= e($o['title']) ?><?= $o['recurrence'] === 'weekly' ? ' <small>↻</small>' : '' ?><?= $tasks ? ' <small class="ev-tasks">☑ ' . $tasks . '</small>' : '' ?></span>
        <span class="agenda-loc"><?= e(implode(' · ', array_filter([$o['category_name'] ?? null, $o['location']]))) ?></span>
      </a>
<?php endforeach;
}

/** Barre de résumé des heures planifiées par catégorie. */
function render_summary(array $occs, DateTimeImmutable $from, DateTimeImmutable $to): void
{
    $start = $from->setTime(0, 0);
    $end = $to->setTime(0, 0)->modify('+1 day');
    $totals = [];
    $total = 0;
    foreach ($occs as $o) {
        $s = max($o['start_dt'], $start);
        $e = min($o['end_dt'], $end);
        $m = (int)(($e->getTimestamp() - $s->getTimestamp()) / 60);
        if ($m <= 0) continue;
        $k = $o['category_name'] ?? 'Sans catégorie';
        $totals[$k] ??= ['min' => 0, 'color' => $o['color']];
        $totals[$k]['min'] += $m;
        $total += $m;
    }
    if (!$totals) return;
    uasort($totals, fn($a, $b) => $b['min'] <=> $a['min']);
    echo '<div class="summary"><span class="summary-total">' . fmt_duration($total) . ' planifiées</span>';
    foreach ($totals as $name => $t) {
        echo '<span class="chip"><i style="background:' . e($t['color']) . '"></i>' . e($name) . ' · ' . fmt_duration($t['min']) . '</span>';
    }
    echo '</div>';
}

/** Icônes de la barre d'onglets (SVG en ligne, couleur du texte). */
function tab_icon(string $name): string
{
    $paths = [
        'agenda'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'tasks'   => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>',
        'stats'   => '<path d="M4 20V11M10 20V5M16 20v-6M2 20h20"/>',
        'account' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/>',
        'more'    => '<circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $paths[$name] . '</svg>';
}

/** Barre d'onglets en bas de l'écran + panneau « Plus » (téléphone uniquement). */
function render_tabbar(array $user): void
{
    $active = $GLOBALS['layout']['active'] ?? '';
    $agenda = $GLOBALS['layout']['agenda'] ?? false;
    $overdue = overdue_task_count((int)$user['id']);
    $more = in_array($active, ['import', 'categories', 'admin'], true);
    ?>
  <nav class="tabbar" aria-label="Onglets">
    <a href="<?= url('agenda') ?>" class="<?= $agenda ? 'on' : '' ?>"><?= tab_icon('agenda') ?>Agenda</a>
    <a href="<?= url('tasks') ?>" class="<?= $active === 'tasks' ? 'on' : '' ?>"><?= tab_icon('tasks') ?>Tâches<?php if ($overdue): ?><b class="tab-badge"><?= $overdue ?></b><?php endif; ?></a>
    <a href="<?= url('stats') ?>" class="<?= $active === 'stats' ? 'on' : '' ?>"><?= tab_icon('stats') ?>Stats</a>
    <a href="<?= url('account') ?>" class="<?= $active === 'account' ? 'on' : '' ?>"><?= tab_icon('account') ?>Compte</a>
    <a href="#plus" class="<?= $more ? 'on' : '' ?>" data-sheet="plus"><?= tab_icon('more') ?>Plus</a>
  </nav>
  <div class="sheet" id="plus">
    <a class="sheet-backdrop" href="#" aria-label="Fermer"></a>
    <div class="sheet-panel" role="dialog" aria-label="Plus">
      <span class="sheet-handle" aria-hidden="true"></span>
      <a href="<?= url('import') ?>" class="<?= $active === 'import' ? 'on' : '' ?>">Importer un emploi du temps</a>
      <a href="<?= url('categories') ?>" class="<?= $active === 'categories' ? 'on' : '' ?>">Catégories</a>
      <?php if (!empty($user['is_admin'])): ?>
        <a href="<?= url('admin') ?>" class="<?= $active === 'admin' ? 'on' : '' ?>">Administration</a>
      <?php endif; ?>
      <button type="button" class="sheet-theme theme-toggle-text">Mode clair / sombre</button>
      <form method="post" action="<?= url('logout') ?>">
        <?= csrf_field() ?>
        <button type="submit" class="sheet-logout">Déconnexion</button>
      </form>
    </div>
  </div>
<?php
}

/* ======================================================================
   Agenda mobile
   ====================================================================== */

const MOIS_COURTS = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/** Initiales pour l'avatar : "Alexandre Yavoedji" -> "AY", "Alex" -> "AL". */
function user_initials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $s = count($words) >= 2
        ? mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1)
        : mb_substr($words[0], 0, 2);
    return mb_strtoupper($s);
}

/** Titre d'un jour façon agenda : ["20 déc.", "Aujourd'hui"] ou ["23 déc.", "mercredi"]. */
function day_label(DateTimeImmutable $d): array
{
    $diff = days_between((new DateTimeImmutable('today'))->format('Y-m-d'), $d->format('Y-m-d'));
    $rel = match ($diff) {
        0 => "Aujourd'hui",
        1 => 'Demain',
        -1 => 'Hier',
        default => mb_strtolower(JOURS[(int)$d->format('N')]),
    };
    return [(int)$d->format('j') . ' ' . MOIS_COURTS[(int)$d->format('n')], $rel];
}

/** Durée lisible : 30 min, 1 h, 1 h 30. */
function duration_label(int $m): string
{
    if ($m < 60) return $m . ' min';
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $h . ' h' . ($r ? ' ' . str_pad((string)$r, 2, '0', STR_PAD_LEFT) : '');
}

/** Créneaux d'un jour, présentation agenda mobile (heure + durée, barre de couleur, titre). */
function render_mobile_events(array $occs, string $day, array $taskCounts): void
{
    if (!$occs) {
        echo '<p class="m-empty">Aucun créneau</p>';
        return;
    }
    foreach ($occs as $o):
        $started = $o['start_dt']->format('Y-m-d') < $day;
        $tasks = task_count_for($taskCounts, $o);
        $sub = implode(' · ', array_filter([$o['location'], $o['category_name'] ?? null])); ?>
      <a class="m-ev" href="<?= url('event') ?>?id=<?= (int)$o['id'] ?>&amp;occ=<?= e($o['occ_date']) ?>">
        <span class="m-ev-time">
          <b><?= $started ? 'Suite' : e($o['start_dt']->format('H:i')) ?></b>
          <small><?= $started ? 'jusqu\'à ' . e($o['end_dt']->format('H:i')) : e(duration_label($o['minutes'])) ?></small>
        </span>
        <span class="m-ev-bar" style="background: <?= e($o['color']) ?>"></span>
        <span class="m-ev-body">
          <b><?= e($o['title']) ?><?= $o['recurrence'] === 'weekly' ? ' <span class="m-ev-icon" title="Se répète">↻</span>' : '' ?><?= $tasks ? ' <span class="ev-tasks">☑ ' . $tasks . '</span>' : '' ?></b>
          <?php if ($sub !== ''): ?><small><?= e($sub) ?></small><?php endif; ?>
        </span>
      </a>
<?php endforeach;
}

