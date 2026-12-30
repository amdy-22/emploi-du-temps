<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

http_response_code(404);
// L'adresse demandée peut être dans un sous-dossier inexistant : on fixe la base des liens relatifs
define('BASE_HREF', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/');

$user = current_user();
render_header('Page introuvable', $user);
?>
<div class="<?= $user ? 'card empty not-found' : 'auth-card' ?>">
  <p class="not-found-code">404</p>
  <h1>Page introuvable</h1>
  <p class="muted">L'adresse demandée n'existe pas ou a été déplacée.</p>
  <p><a class="btn btn-primary" href="<?= url($user ? 'week' : 'login') ?>"><?= $user ? 'Retour à mon emploi du temps' : 'Se connecter' ?></a></p>
</div>
<?php render_footer();