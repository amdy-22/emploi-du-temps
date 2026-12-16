<?php
declare(strict_types=1);

function render_header(string $title, ?array $user = null): void
{
    $flashes = take_flashes();
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · <?= e(app_name()) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= $user ? 'is-app' : 'is-guest' ?>">
<?php if ($user): ?>
  <header class="topbar">
    <a class="brand" href="week.php"><span class="brand-dot"></span><?= e(app_name()) ?></a>
    <nav class="nav">
      <a href="week.php" class="<?= $page === 'week.php' ? 'active' : '' ?>">Semaine</a>
      <a href="list.php" class="<?= $page === 'list.php' ? 'active' : '' ?>">Liste</a>
      <a href="categories.php" class="<?= $page === 'categories.php' ? 'active' : '' ?>">Catégories</a>
      <a href="account.php" class="<?= $page === 'account.php' ? 'active' : '' ?>">Compte</a>
      <form method="post" action="logout.php" class="inline">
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
    ?>
  </main>
  <script src="assets/app.js"></script>
</body>
</html>
<?php
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
}
