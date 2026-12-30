<?php
declare(strict_types=1);
// Agenda façon application mobile : en-tête du mois, onglets, programme du jour choisi
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$sel = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
$k = $sel->format('Y-m-d');
$first = $sel->modify('first day of this month');

$occs = occurrences_between($uid, $sel, $sel);

// Mini-calendrier : semaines complètes (lundi -> dimanche) couvrant le mois
$gridStart = monday_of($first);
$gridEnd = monday_of($first->modify('last day of this month'))->modify('+6 days');
$busy = occurrences_by_day(occurrences_between($uid, $gridStart, $gridEnd), $gridStart, $gridEnd);
$taskCounts = open_task_counts($uid);

$monthTitle = MOIS[(int)$sel->format('n')] . ($sel->format('Y') !== date('Y') ? ' ' . $sel->format('Y') : '');
[$dayMain, $dayRel] = day_label($sel);

render_header('Agenda', $user, 'agenda');
?>
<div class="narrow m-agenda">
  <header class="m-head">
    <a class="avatar" href="<?= url('account') ?>" title="Mon compte"><?= e(user_initials($user['name'])) ?></a>
    <h1 class="m-title"><?= e($monthTitle) ?></h1>
    <nav class="m-nav">
      <a class="icon-btn" href="?date=<?= $first->modify('-1 month')->format('Y-m-d') ?>" aria-label="Mois précédent">‹</a>
      <a class="icon-btn" href="?date=<?= $first->modify('+1 month')->format('Y-m-d') ?>" aria-label="Mois suivant">›</a>
    </nav>
  </header>

  <div class="m-tabs">
    <a class="on" href="<?= url('agenda') ?>?date=<?= e($k) ?>">Agenda</a>
    <a href="<?= url('day') ?>?date=<?= e($k) ?>">Jour</a>
    <?php if ($k !== date('Y-m-d')): ?>
      <a class="m-today" href="<?= url('agenda') ?>">Aujourd'hui</a>
    <?php endif; ?>
  </div>

  <div class="mcal" data-prev="?date=<?= $first->modify('-1 month')->format('Y-m-d') ?>" data-next="?date=<?= $first->modify('+1 month')->format('Y-m-d') ?>">
    <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $l): ?><span class="mcal-dow"><?= $l ?></span><?php endforeach; ?>
    <?php for ($d = $gridStart; $d <= $gridEnd; $d = $d->modify('+1 day')):
        $dk = $d->format('Y-m-d');
        $out = $d->format('n') !== $first->format('n');
        $cls = trim(($out ? 'is-out ' : '') . ($dk === date('Y-m-d') ? 'is-today ' : '') . ($dk === $k ? 'is-sel' : '')); ?>
      <a class="mcal-day <?= $cls ?>" href="?date=<?= $dk ?>" aria-label="<?= e(date_fr($d)) ?>">
        <?php if ($out && (int)$d->format('j') === 1): ?><small><?= e(MOIS_COURTS[(int)$d->format('n')]) ?></small><?php endif; ?>
        <span><?= (int)$d->format('j') ?></span>
        <?php if (!empty($busy[$dk])): ?><i aria-label="créneaux prévus"></i><?php endif; ?>
      </a>
    <?php endfor; ?>
  </div>

  <section class="m-day">
    <h2 class="m-day-title <?= $dayRel === "Aujourd'hui" ? 'is-today' : '' ?>"><?= e($dayMain) ?> <span><?= e($dayRel) ?></span></h2>
    <?php render_mobile_events($occs, $k, $taskCounts); ?>
  </section>
</div>
<?php render_footer();
