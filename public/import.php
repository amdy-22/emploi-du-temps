<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/importer.php';
$user = require_login();
$uid = (int)$user['id'];

$error = '';
$preview = $_SESSION['import'] ?? null;

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel') {
        unset($_SESSION['import']);
        redirect('import');
    }

    if ($action === 'confirm' && $preview && $preview['valid']) {
        $n = import_commit($uid, $preview['valid']);
        unset($_SESSION['import']);
        flash('success', "$n créneau(x) importé(s).");
        redirect('week?date=' . urlencode($preview['valid'][0]['start_date']));
    }

    if ($action === 'upload') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            $error = 'Choisissez un fichier.';
        } elseif ($f['size'] > 2 * 1024 * 1024) {
            $error = 'Fichier trop volumineux (2 Mo maximum).';
        } else {
            try {
                $rows = import_read_file($f['tmp_name'], $f['name']);
                [$valid, $errs, $cols] = import_analyse($uid, $rows);
                $preview = ['name' => $f['name'], 'valid' => $valid, 'errors' => $errs];
                $_SESSION['import'] = $preview;
            } catch (RuntimeException $ex) {
                $error = $ex->getMessage();
                $preview = null;
                unset($_SESSION['import']);
            }
        }
    }
}

render_header('Importer', $user, 'import');
?>
<div class="narrow">
<div class="page-head">
  <h1>Importer un emploi du temps</h1>
  <p class="muted">Depuis un fichier Excel (.xlsx) ou CSV, par exemple le planning de cours fourni par votre école.</p>
</div>

<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($preview): ?>
  <section class="card">
    <h2>Aperçu de « <?= e($preview['name']) ?> »</h2>
    <p><strong><?= count($preview['valid']) ?></strong> ligne(s) prête(s) à importer<?= $preview['errors'] ? ', <strong class="text-danger">' . count($preview['errors']) . '</strong> ligne(s) ignorée(s)' : '' ?>.</p>
    <?php if ($preview['errors']): ?>
      <details class="import-errors" open>
        <summary>Lignes ignorées</summary>
        <ul>
          <?php foreach ($preview['errors'] as $line => $msg): ?>
            <li>Ligne <?= (int)$line ?> : <?= e($msg) ?></li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>
    <?php if ($preview['valid']): ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Ligne</th><th>Titre</th><th>Date</th><th>Horaire</th><th>Répétition</th><th>Catégorie</th><th>Lieu</th></tr></thead>
          <tbody>
          <?php foreach (array_slice($preview['valid'], 0, 100) as $d): ?>
            <tr>
              <td class="muted"><?= (int)$d['_line'] ?></td>
              <td><?= e($d['title']) ?></td>
              <td><?= e(date_short(new DateTimeImmutable($d['start_date']))) ?></td>
              <td><?= e($d['start_time'] . ' – ' . $d['end_time']) ?><?= $d['end_offset_days'] ? ' <small class="muted">(+' . (int)$d['end_offset_days'] . ' j)</small>' : '' ?></td>
              <td class="small"><?= e(recurrence_label($d) ?: '–') ?></td>
              <td><?= e($d['_category_name'] ?: '–') ?></td>
              <td><?= e($d['location'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (count($preview['valid']) > 100): ?><p class="muted small">… et <?= count($preview['valid']) - 100 ?> autre(s).</p><?php endif; ?>
    <?php endif; ?>
    <form method="post" class="actions">
      <?= csrf_field() ?>
      <?php if ($preview['valid']): ?>
        <button type="submit" name="action" value="confirm" class="btn btn-primary">Importer <?= count($preview['valid']) ?> créneau(x)</button>
      <?php endif; ?>
      <button type="submit" name="action" value="cancel" class="btn">Annuler</button>
    </form>
  </section>
<?php else: ?>
  <form method="post" enctype="multipart/form-data" class="card form-wide">
    <?= csrf_field() ?>
    <label>Fichier (.xlsx ou .csv, 2 Mo max)
      <input type="file" name="file" accept=".xlsx,.csv,text/csv" required>
    </label>
    <div class="actions">
      <button type="submit" name="action" value="upload" class="btn btn-primary">Analyser le fichier</button>
      <a class="btn" href="<?= url('import-modele') ?>">Télécharger le modèle</a>
    </div>
  </form>

  <section class="card form-wide">
    <h2>Format attendu</h2>
    <p class="small">Une ligne d'en-tête, puis un créneau par ligne. Rien n'est enregistré avant votre confirmation.</p>
    <table class="table small format-table">
      <thead><tr><th>Colonne</th><th>Obligatoire</th><th>Exemple</th></tr></thead>
      <tbody>
        <tr><td>Titre</td><td>oui</td><td>Cours de 5G Core</td></tr>
        <tr><td>Date</td><td>oui</td><td>15/12/2026 (date de la 1re séance pour une série)</td></tr>
        <tr><td>Début / Fin</td><td>oui</td><td>08:00 / 10h30</td></tr>
        <tr><td>Date de fin</td><td>non</td><td>pour un créneau sur plusieurs jours</td></tr>
        <tr><td>Jours</td><td>non</td><td>Lun, Mer (rend le créneau récurrent)</td></tr>
        <tr><td>Une semaine sur</td><td>non</td><td>2 pour les semaines A/B</td></tr>
        <tr><td>Jusqu'au</td><td>non</td><td>30/06/2027</td></tr>
        <tr><td>Catégorie</td><td>non</td><td>Cours (créée si elle n'existe pas)</td></tr>
        <tr><td>Lieu, Notes</td><td>non</td><td>Salle B2, M. Houngbo</td></tr>
        <tr><td>Rappel</td><td>non</td><td>minutes avant : 5, 10, 15, 30, 60, 120 ou 1440</td></tr>
      </tbody>
    </table>
  </section>
<?php endif; ?>
</div>
<?php render_footer();
