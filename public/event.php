<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$occ = parse_date($_GET['occ'] ?? $_POST['occ'] ?? null)?->format('Y-m-d');
$event = null;

if ($id) {
    $event = find_event($uid, $id);
    if (!$event) {
        http_response_code(404);
        flash('error', 'Créneau introuvable.');
        redirect('week');
    }
}
$isSeries = $event && $event['recurrence'] === 'weekly';
if (!$isSeries) $occ = $event ? $event['start_date'] : null;

$categories = get_categories($uid);
$errors = [];
$conflicts = [];
$back = 'week?date=' . urlencode($occ ?? ($event['start_date'] ?? date('Y-m-d')));

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete' && $event) {
        delete_event($uid, $id);
        flash('success', $isSeries ? 'Série supprimée.' : 'Créneau supprimé.');
        redirect($back);
    }

    if ($action === 'skip' && $isSeries && $occ) {
        add_exception($uid, $id, $occ);
        flash('success', 'Occurrence du ' . date_fr(new DateTimeImmutable($occ)) . ' supprimée.');
        redirect($back);
    }

    if ($action === 'restore' && $event && $event['parent_id']) {
        restore_occurrence($uid, $event);
        flash('success', 'Occurrence remise comme le reste de la série.');
        redirect('week?date=' . urlencode($event['original_date']));
    }

    if ($action === 'duplicate' && $event) {
        $copy = $event;
        $copy['title'] = mb_substr($event['title'] . ' (copie)', 0, 150);
        $copy['parent_id'] = null;
        $copy['original_date'] = null;
        $newId = save_event($uid, $copy);
        flash('success', 'Créneau dupliqué.');
        redirect('event?id=' . $newId);
    }

    // Enregistrement
    $scope = ($isSeries && $occ && ($_POST['scope'] ?? 'occurrence') === 'occurrence') ? 'occurrence' : 'series';
    $in = $_POST;
    if ($scope === 'occurrence') unset($in['weekly']);
    // Sans JavaScript, les dates affichées sont celles de l'occurrence : on les ramène au début de la série
    if ($scope === 'series' && $isSeries && ($_POST['dates_scope'] ?? '') === 'occurrence'
        && parse_date($in['start_date'] ?? null) && parse_date($in['end_date'] ?? null)) {
        $span = days_between($in['start_date'], $in['end_date']);
        $in['start_date'] = $event['start_date'];
        $in['end_date'] = (new DateTimeImmutable($event['start_date']))->modify("+$span days")->format('Y-m-d');
    }
    [$data, $errors] = validate_event($uid, $in);

    if (!$errors) {
        $conflicts = $scope === 'occurrence'
            ? find_conflicts($uid, $data, null, [$id, $occ])
            : find_conflicts($uid, $data, $event ? $id : null);

        if (!$conflicts || !empty($_POST['force'])) {
            try {
                if ($scope === 'occurrence') {
                    detach_occurrence($uid, $event, $occ, $data);
                    flash('success', 'Occurrence du ' . date_fr(new DateTimeImmutable($occ)) . ' modifiée.');
                } else {
                    save_event($uid, $data, $event ? $id : null);
                    flash('success', $event ? 'Créneau mis à jour.' : 'Créneau ajouté.');
                }
                redirect('week?date=' . urlencode($data['start_date']));
            } catch (QuotaExceeded $e) {
                flash('error', $e->getMessage());   // le formulaire reste rempli
            }
        }
    }
    $form = $data;
    $form['scope'] = $scope;
} elseif ($event) {
    $form = $event;
    $form['start_time'] = hm($event['start_time']);
    $form['end_time'] = hm($event['end_time']);
    $form['end_date'] = (new DateTimeImmutable($event['start_date']))->modify('+' . (int)$event['end_offset_days'] . ' days')->format('Y-m-d');
    $form['scope'] = 'occurrence';
    if ($isSeries && $occ) {
        $form['start_date'] = $occ;
        $form['end_date'] = (new DateTimeImmutable($occ))->modify('+' . (int)$event['end_offset_days'] . ' days')->format('Y-m-d');
    }
} else {
    $date = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
    $start = parse_time($_GET['start'] ?? null) ?? '08:00';
    $endMin = minutes($start) + 60;
    $form = [
        'title' => '', 'location' => '', 'notes' => '',
        'start_date' => $date->format('Y-m-d'),
        'end_date' => $date->format('Y-m-d'),
        'start_time' => $start,
        'end_time' => $endMin >= 1440 ? '23:59' : minutes_to_hm($endMin),
        'category_id' => $categories[0]['id'] ?? null,
        'recurrence' => 'none', 'weekdays' => $date->format('N'), 'week_interval' => 1,
        'repeat_until' => null, 'reminder_minutes' => null, 'scope' => 'series',
    ];
}

$weekly = ($form['recurrence'] ?? 'none') === 'weekly' || ($isSeries && ($form['scope'] ?? '') === 'occurrence');
$selectedDays = !empty($form['weekdays']) ? array_map('intval', explode(',', (string)$form['weekdays'])) : [];
if (!$selectedDays && ($d = parse_date($form['start_date']))) $selectedDays = [(int)$d->format('N')];
$showScope = $isSeries && $occ;
$occScope = $showScope && ($form['scope'] ?? 'occurrence') === 'occurrence';

// Dates à basculer en JS selon la portée choisie
$seriesStart = $event['start_date'] ?? '';
$seriesEnd = $event ? (new DateTimeImmutable($event['start_date']))->modify('+' . (int)$event['end_offset_days'] . ' days')->format('Y-m-d') : '';
$occEnd = $occ && $event ? (new DateTimeImmutable($occ))->modify('+' . (int)$event['end_offset_days'] . ' days')->format('Y-m-d') : '';

$tasks = $event ? tasks_for_event($uid, $id, $isSeries ? $occ : null) : [];
$parent = $event && $event['parent_id'] ? find_event($uid, (int)$event['parent_id']) : null;

render_header($event ? 'Modifier un créneau' : 'Nouveau créneau', $user, 'week');
?>
<div class="narrow">
<div class="page-head">
  <a href="<?= e($back) ?>" class="back">← Retour à la semaine</a>
  <h1><?= $event ? 'Modifier le créneau' : 'Nouveau créneau' ?></h1>
  <?php if ($isSeries): ?>
    <p class="muted"><?= e(recurrence_label($event)) ?><?= $occ ? ' · occurrence du ' . e(date_fr(new DateTimeImmutable($occ))) : '' ?></p>
  <?php endif; ?>
  <?php if ($parent): ?>
    <p class="muted">Occurrence du <?= e(date_fr(new DateTimeImmutable($event['original_date']))) ?> modifiée individuellement, dans la série « <a href="<?= url('event') ?>?id=<?= (int)$parent['id'] ?>"><?= e($parent['title']) ?></a> ».</p>
  <?php endif; ?>
</div>

<?php if ($conflicts): ?>
  <div class="flash flash-warn">
    <strong>Attention, ce créneau en chevauche <?= count($conflicts) ?> autre<?= count($conflicts) > 1 ? 's' : '' ?> :</strong>
    <ul class="conflicts">
      <?php foreach (array_slice($conflicts, 0, 5) as $c): ?>
        <li><?= e($c['title']) ?> · <?= e(date_short($c['start_dt'])) ?>, <?= e(occ_time_label($c)) ?></li>
      <?php endforeach; ?>
      <?php if (count($conflicts) > 5): ?><li>… et <?= count($conflicts) - 5 ?> autre(s)</li><?php endif; ?>
    </ul>
    Vous pouvez modifier l'horaire ci-dessous, ou enregistrer quand même.
  </div>
<?php endif; ?>

<form method="post" class="card form-grid" id="event-form" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php if ($occ && $isSeries): ?><input type="hidden" name="occ" value="<?= e($occ) ?>"><?php endif; ?>

  <?php if ($showScope): ?>
  <fieldset class="span-2 scope" data-occ-start="<?= e($occ) ?>" data-occ-end="<?= e($occEnd) ?>"
            data-series-start="<?= e($seriesStart) ?>" data-series-end="<?= e($seriesEnd) ?>">
    <legend>Modifier</legend>
    <input type="hidden" name="dates_scope" id="dates_scope" value="<?= $occScope ? 'occurrence' : 'series' ?>">
    <label class="check"><input type="radio" name="scope" value="occurrence" <?= $occScope ? 'checked' : '' ?>> Cette occurrence seulement (<?= e(date_short(new DateTimeImmutable($occ))) ?>)</label>
    <label class="check"><input type="radio" name="scope" value="series" <?= !$occScope ? 'checked' : '' ?>> Toute la série</label>
  </fieldset>
  <?php endif; ?>

  <label class="span-2">Titre
    <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="150" placeholder="Ex. Cours de réseaux, Sport, Réunion..." <?= $event ? '' : 'autofocus' ?>>
  </label>
  <?= field_error($errors, 'title') ?>

  <label>Début
    <span class="dt"><input type="date" name="start_date" id="start_date" value="<?= e($form['start_date']) ?>" required>
    <input type="time" name="start_time" value="<?= e(hm((string)$form['start_time'])) ?>" required></span>
  </label>
  <label>Fin
    <span class="dt"><input type="date" name="end_date" id="end_date" value="<?= e($form['end_date'] ?? $form['start_date']) ?>" required>
    <input type="time" name="end_time" value="<?= e(hm((string)$form['end_time'])) ?>" required></span>
  </label>
  <?= field_error($errors, 'start_date') ?><?= field_error($errors, 'start_time') ?><?= field_error($errors, 'end_date') ?><?= field_error($errors, 'end_time') ?>

  <label>Catégorie
    <select name="category_id">
      <option value="">Sans catégorie</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= (int)$form['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Rappel (notification et email)
    <select name="reminder_minutes">
      <option value="">Aucun</option>
      <?php foreach (REMINDER_CHOICES as $m => $label): ?>
        <option value="<?= $m ?>" <?= ($form['reminder_minutes'] ?? null) !== null && (int)$form['reminder_minutes'] === $m ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?= field_error($errors, 'category_id') ?><?= field_error($errors, 'reminder_minutes') ?>

  <label class="span-2">Lieu
    <input type="text" name="location" value="<?= e($form['location']) ?>" maxlength="150" placeholder="Salle, adresse, lien visio...">
  </label>
  <?= field_error($errors, 'location') ?>

  <fieldset class="span-2 repeat" id="repeat-box" <?= $occScope ? 'hidden' : '' ?>>
    <label class="check">
      <input type="checkbox" name="weekly" value="1" id="weekly" <?= $weekly ? 'checked' : '' ?>>
      Se répète
    </label>
    <div class="repeat-options" id="repeat-options" <?= $weekly ? '' : 'hidden' ?>>
      <label>Fréquence
        <select name="week_interval">
          <?php foreach ([1 => 'Chaque semaine', 2 => 'Une semaine sur deux (semaines A/B)', 3 => 'Une semaine sur trois', 4 => 'Une semaine sur quatre'] as $n => $label): ?>
            <option value="<?= $n ?>" <?= (int)($form['week_interval'] ?? 1) === $n ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <p class="muted small hint-ab">Semaines A/B : créez la série A à partir d'une semaine A, et la série B à partir de la semaine suivante, toutes deux « une semaine sur deux ».</p>
      <div class="days">
        <?php foreach (JOURS_COURTS as $n => $label): ?>
          <label class="day-toggle">
            <input type="checkbox" name="weekdays[]" value="<?= $n ?>" <?= in_array($n, $selectedDays, true) ? 'checked' : '' ?>>
            <span><?= $label ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <?= field_error($errors, 'weekdays') ?><?= field_error($errors, 'week_interval') ?>
      <label>Jusqu'au (optionnel)
        <input type="date" name="repeat_until" value="<?= e($form['repeat_until'] ?? '') ?>">
      </label>
      <?= field_error($errors, 'repeat_until') ?>
    </div>
  </fieldset>

  <label class="span-2">Notes
    <textarea name="notes" rows="3" maxlength="5000" placeholder="Professeur, matériel à prévoir..."><?= e($form['notes']) ?></textarea>
  </label>
  <?= field_error($errors, 'notes') ?>

  <div class="span-2 actions">
    <button type="submit" name="action" value="save" class="btn btn-primary"><?= $event ? 'Enregistrer' : 'Ajouter' ?></button>
    <?php if ($conflicts): ?>
      <button type="submit" name="force" value="1" class="btn btn-warn">Enregistrer quand même</button>
    <?php endif; ?>
    <a href="<?= e($back) ?>" class="btn">Annuler</a>
    <span class="muted small kbd-hint">Ctrl + Entrée pour enregistrer</span>
  </div>
</form>

<?php if ($event): ?>
<div class="card">
  <h2>Tâches liées<?= $isSeries && $occ ? ' (séance du ' . e(date_short(new DateTimeImmutable($occ))) . ')' : '' ?></h2>
  <?php if (!$tasks): ?><p class="muted small">Aucune tâche. Ex. : devoir à rendre, chapitre à relire...</p><?php endif; ?>
  <ul class="task-list">
    <?php foreach ($tasks as $t): ?>
      <li class="<?= $t['done_at'] ? 'is-done' : '' ?>">
        <form method="post" action="<?= url('tasks') ?>" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <input type="hidden" name="back" value="event?id=<?= $id ?>&occ=<?= e((string)$occ) ?>">
          <button type="submit" name="action" value="toggle" class="check-btn" aria-label="Cocher"><?= $t['done_at'] ? '☑' : '☐' ?></button>
        </form>
        <span class="task-title"><?= e($t['title']) ?><?= $t['due_date'] ? ' <small class="muted">· pour le ' . e(date_short(new DateTimeImmutable($t['due_date']))) . '</small>' : '' ?></span>
        <form method="post" action="<?= url('tasks') ?>" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <input type="hidden" name="back" value="event?id=<?= $id ?>&occ=<?= e((string)$occ) ?>">
          <button type="submit" name="action" value="delete" class="link muted" aria-label="Supprimer la tâche">✕</button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
  <form method="post" action="<?= url('tasks') ?>" class="task-add">
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= $id ?>">
    <input type="hidden" name="occ_date" value="<?= $isSeries ? e((string)$occ) : '' ?>">
    <input type="hidden" name="back" value="event?id=<?= $id ?>&occ=<?= e((string)$occ) ?>">
    <input type="text" name="title" maxlength="200" placeholder="Nouvelle tâche" required>
    <input type="date" name="due_date" value="<?= e((string)($occ ?? $event['start_date'])) ?>" aria-label="Pour le">
    <button type="submit" name="action" value="create" class="btn btn-small">Ajouter</button>
  </form>
</div>

<div class="card danger-zone">
  <form method="post" class="inline">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <button type="submit" name="action" value="duplicate" class="btn">Dupliquer</button>
  </form>
  <?php if ($parent): ?>
  <form method="post" class="inline" data-confirm="Annuler la modification et remettre cette séance comme le reste de la série ?">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <button type="submit" name="action" value="restore" class="btn">Rétablir comme la série</button>
  </form>
  <?php endif; ?>
  <?php if ($isSeries && $occ): ?>
  <form method="post" class="inline" data-confirm="Supprimer uniquement l'occurrence du <?= e(date_fr(new DateTimeImmutable($occ))) ?> ?">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <input type="hidden" name="occ" value="<?= e($occ) ?>">
    <button type="submit" name="action" value="skip" class="btn btn-warn">Supprimer cette occurrence</button>
  </form>
  <?php endif; ?>
  <form method="post" class="inline" data-confirm="<?= $isSeries ? 'Supprimer toute la série ? Cette action est définitive.' : 'Supprimer ce créneau ? Cette action est définitive.' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <?php if ($occ && $isSeries): ?><input type="hidden" name="occ" value="<?= e($occ) ?>"><?php endif; ?>
    <button type="submit" name="action" value="delete" class="btn btn-danger"><?= $isSeries ? 'Supprimer toute la série' : 'Supprimer' ?></button>
  </form>
</div>
<?php endif; ?>
</div>
<?php render_footer();
