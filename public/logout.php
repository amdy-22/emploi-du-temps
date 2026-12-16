<?php
require __DIR__ . '/../app/bootstrap.php';

if (is_post()) {
    csrf_check();
    logout_user();
    flash('info', 'Vous êtes déconnecté.');
}
redirect('login.php');
