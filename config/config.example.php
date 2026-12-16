<?php
// Copier ce fichier en config.php et l'adapter à votre environnement.
return [
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'emploi_du_temps',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name'     => 'Mon Emploi du Temps',
        'timezone' => 'Africa/Porto-Novo',
        // Mettre à false pour fermer les inscriptions publiques
        'registration_open' => true,
        // Affiche les erreurs PHP détaillées (à désactiver en production)
        'debug' => false,
    ],
];
