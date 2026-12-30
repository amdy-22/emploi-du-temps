<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (is_post()) {
    csrf_check();
    logout_user();
    // Vide le cache du navigateur (pages enregistrées pour le hors ligne) en HTTPS
    header('Clear-Site-Data: "cache"');
    flash('info', 'Vous êtes déconnecté.');
}
redirect('login');
