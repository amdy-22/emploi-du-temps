<?php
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
        redirect('week.php');
    }
}

$categories = get_categories($uid);
$errors = [];

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? 'save';
    $back = 'week.php?date=' . urlencode($occ ?? input('start_date') ?: date('Y-m-d'));

    if ($action === 'delete' && $event) {
        delete_event($uid, $id);
        flash('success', 'Créneau supprimé.');
        redirect($back);
    }

    if ($action === 'skip' && $event && $occ && $event['recurrence'] === 'weekly') {
        add_exception($uid, $id, $occ);
        flash('success', 'Occurrence du ' . date_fr(new DateTimeImmutable($occ)) . ' supprimée.');
        redirect($back);
    }

    if ($action === 'duplicate' && $event) {
        $copy = $event;
        $copy['title'] = mb_substr($event['title'] . ' (copie)', 0, 150);
        $newId = save_event($uid, $copy);
        flash('success', 'Créneau dupliqué.');
        redirect('event.php?id=' . $newId);
    }

    [$data, $errors] = validate_event($uid, $_POST);
    if (!$errors) {
        save_event($uid, $data, $event ? $id : null);
        flash('success', $event ? 'Créneau mis à jour.' : 'Créneau ajouté.');
        redirect('week.php?date=' . urlencode($data['start_date']));
    }
    $form = $data;
} elseif ($event) {
    $form = $event;
    $form['start_time'] = hm($event['start_time']);
    $form['end_time'] = hm($event['end_time']);
} else {
    $date = parse_date($_GET['date'] ?? null) ?? new DateTimeImmutable('today');
    $start = parse_time($_GET['start'] ?? null) ?? '08:00';
    $end = sprintf('%02d:%02d', min(23, intdiv(minutes($start) + 60, 60)), (minutes($start) + 60) % 60);
    if (minutes($end) <= minutes($start)) $end = '23:59';
    $form = [
        'title' => '', 'location' => '', 'notes' => '',
        'start_date' => $date->format('Y-m-d'),
        'start_time' => $start, 'end_time' => $end,
        'category_id' => $categories[0]['id'] ?? null,
        'recurrence' => 'none',
        'weekdays' => (string)$date->format('N'),
        'repeat_until' => null,
    ];
}

$weekly = ($form['recurrence'] ?? 'none') === 'weekly';
$selectedDays = $form['weekdays'] ? array_map('intval', explode(',', (string)$form['weekdays'])) : [];
if (!$selectedDays && ($d = parse_date($form['start_date']))) $selectedDays = [(int)$d->format('N')];

render_header($event ? 'Modifier un créneau' : 'Nouveau créneau', $user);
?>
<div class="page-head">
  <a href="week.php?date=<?= e($occ ?? $form['start_date']) ?>" class="back">← Retour à la semaine</a>
  <h1><?= $event ? 'Modifier le créneau' : 'Nouveau créneau' ?></h1>
  <?php if ($event && $weekly): ?>
    <p class="muted"><?= e(recurrence_label($event)) ?>. Les modifications s'appliquent à toute la série.</p>
  <?php endif; ?>
</div>

<form method="post" class="card form-grid" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <?php if ($occ): ?><input type="hidden" name="occ" value="<?= e($occ) ?>"><?php endif; ?>

  <label class="span-2">Titre
    <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="150" placeholder="Ex. Cours de réseaux, Sport, Réunion..." autofocus>
  </label>
  <?= field_error($errors, 'title') ?>

  <label>Date
    <input type="date" name="start_date" id="start_date" value="<?= e($form['start_date']) ?>" required>
  </label>
  <label>Catégorie
    <select name="category_id">
      <option value="">Sans catégorie</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= (int)$form['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?= field_error($errors, 'start_date') ?><?= field_error($errors, 'category_id') ?>

  <label>Début
    <input type="time" name="start_time" value="<?= e($form['start_time']) ?>" required>
  </label>
  <label>Fin
    <input type="time" name="end_time" value="<?= e($form['end_time']) ?>" required>
  </label>
  <?= field_error($errors, 'start_time') ?><?= field_error($errors, 'end_time') ?>

  <label class="span-2">Lieu
    <input type="text" name="location" value="<?= e($form['location']) ?>" maxlength="150" placeholder="Salle, adresse, lien visio...">
  </label>
  <?= field_error($errors, 'location') ?>

  <fieldset class="span-2 repeat">
    <label class="check">
      <input type="checkbox" name="weekly" value="1" id="weekly" <?= $weekly ? 'checked' : '' ?>>
      Se répète chaque semaine
    </label>
    <div class="repeat-options" id="repeat-options" <?= $weekly ? '' : 'hidden' ?>>
      <div class="days">
        <?php foreach (JOURS_COURTS as $n => $label): ?>
          <label class="day-toggle">
            <input type="checkbox" name="weekdays[]" value="<?= $n ?>" <?= in_array($n, $selectedDays, true) ? 'checked' : '' ?>>
            <span><?= $label ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <?= field_error($errors, 'weekdays') ?>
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
    <a href="week.php?date=<?= e($occ ?? $form['start_date']) ?>" class="btn">Annuler</a>
  </div>
</form>

<?php if ($event): ?>
<div class="card danger-zone">
  <form method="post" class="inline">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <button type="submit" name="action" value="duplicate" class="btn">Dupliquer</button>
  </form>
  <?php if ($weekly && $occ): ?>
  <form method="post" class="inline" data-confirm="Supprimer uniquement l'occurrence du <?= e(date_fr(new DateTimeImmutable($occ))) ?> ?">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <input type="hidden" name="occ" value="<?= e($occ) ?>">
    <button type="submit" name="action" value="skip" class="btn btn-warn">Supprimer cette occurrence seulement</button>
  </form>
  <?php endif; ?>
  <form method="post" class="inline" data-confirm="<?= $weekly ? 'Supprimer toute la série ? Cette action est définitive.' : 'Supprimer ce créneau ? Cette action est définitive.' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <?php if ($occ): ?><input type="hidden" name="occ" value="<?= e($occ) ?>"><?php endif; ?>
    <button type="submit" name="action" value="delete" class="btn btn-danger"><?= $weekly ? 'Supprimer toute la série' : 'Supprimer' ?></button>
  </form>
</div>
<?php endif; ?>
<?php render_footer();
