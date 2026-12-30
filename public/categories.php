<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$uid = (int)$user['id'];

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $name = input('name');
    $color = input('color', '#4f46e5');

    if ($action === 'delete') {
        $st = db()->prepare('DELETE FROM categories WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        flash('success', 'Catégorie supprimée. Ses créneaux sont conservés sans catégorie.');
        redirect('categories');
    }

    if ($name === '' || mb_strlen($name) > 60) {
        flash('error', 'Le nom doit contenir entre 1 et 60 caractères.');
        redirect('categories');
    }
    if (!valid_color($color)) $color = '#4f46e5';

    try {
        if ($action === 'update' && find_category($uid, $id)) {
            db()->prepare('UPDATE categories SET name = ?, color = ? WHERE id = ? AND user_id = ?')
                ->execute([$name, $color, $id, $uid]);
            flash('success', 'Catégorie mise à jour.');
        } elseif ($action === 'create') {
            quota_check($uid, 'categories');
            db()->prepare('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)')
                ->execute([$uid, $name, $color]);
            flash('success', 'Catégorie ajoutée.');
        }
    } catch (PDOException $e) {
        if ($e->errorInfo[1] === 1062) {
            flash('error', 'Une catégorie porte déjà ce nom.');
        } else {
            throw $e;
        }
    }
    redirect('categories');
}

$st = db()->prepare(
    'SELECT c.id, c.name, c.color, COUNT(e.id) AS n
       FROM categories c LEFT JOIN events e ON e.category_id = c.id
      WHERE c.user_id = ?
      GROUP BY c.id, c.name, c.color
      ORDER BY c.name'
);
$st->execute([$uid]);
$categories = $st->fetchAll();

render_header('Catégories', $user, 'categories');
?>
<div class="narrow">
<div class="page-head">
  <h1>Catégories</h1>
  <p class="muted">Chaque catégorie a sa couleur dans l'emploi du temps.</p>
</div>

<div class="card">
  <?php foreach ($categories as $c): ?>
    <div class="cat-row">
      <form method="post" class="cat-form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input type="color" name="color" value="<?= e($c['color']) ?>" aria-label="Couleur">
        <input type="text" name="name" value="<?= e($c['name']) ?>" maxlength="60" required aria-label="Nom">
        <span class="muted small"><?= (int)$c['n'] ?> créneau<?= $c['n'] > 1 ? 'x' : '' ?></span>
        <button type="submit" name="action" value="update" class="btn btn-small">Enregistrer</button>
      </form>
      <form method="post" class="inline" data-confirm="Supprimer la catégorie « <?= e($c['name']) ?> » ? Ses créneaux seront conservés sans catégorie.">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <button type="submit" name="action" value="delete" class="btn btn-small btn-danger">Supprimer</button>
      </form>
    </div>
  <?php endforeach; ?>
  <?php if (!$categories): ?><p class="muted">Aucune catégorie pour l'instant.</p><?php endif; ?>
</div>

<h2>Nouvelle catégorie</h2>
<form method="post" class="card cat-form">
  <?= csrf_field() ?>
  <input type="color" name="color" value="#0ea5e9" aria-label="Couleur">
  <input type="text" name="name" maxlength="60" required placeholder="Ex. Stage, Église, Projet perso...">
  <button type="submit" name="action" value="create" class="btn btn-primary">Ajouter</button>
</form>
</div>
<?php render_footer();
