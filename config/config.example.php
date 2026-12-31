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
        // Adresse publique du site, SANS slash final. Sert aux liens envoyés par email
        // et à la tâche cron des rappels. Ex. : https://monedt.alwaysdata.net
        'url'      => 'http://localhost:8000',
        // Lien « Code source » du pied de page (vide = pas de lien)
        'source_url' => 'https://github.com/amdy-22/emploi-du-temps',
        // Mettre à false pour fermer les inscriptions publiques
        'registration_open' => true,
        // Accès réservé à une liste d'adresses (phase de test). Vide = tout le monde.
        // Ex. : ['alexamdy22@gmail.com', 'collegue@moov-africa.bj']
        'allowed_emails' => [],
        // Exiger la confirmation de l'adresse email avant de pouvoir se connecter
        'require_email_verification' => true,
        // Durée de connexion : déconnexion après ce nombre de jours sans visite
        'session_days' => 30,
        // En HTTPS, impose HTTPS au navigateur pendant 1 an (en-tête HSTS). Il vaut pour tout le nom
        // de domaine : sous WinFiol, il s'applique aussi à WinFiol, qui doit donc être en HTTPS.
        'hsts' => true,
        // Adresse affichée sur la page « Vos données » pour les questions (facultatif)
        'contact_email' => '',
        // Proxy de l'hébergeur (AlwaysData...) qui transmet l'IP du visiteur et le HTTPS dans des en-têtes.
        // 'auto' : reconnu quand la connexion vient d'une adresse privée ; ou une liste d'adresses ; ou false.
        // La page Admin > « Connexion vue par l'application » montre le résultat.
        'trust_proxy' => 'auto',
        // Affiche les erreurs PHP détaillées (à désactiver en production)
        'debug' => false,
    ],
    'push' => [
        // Notifications sur téléphone et ordinateur (Web Push). Laisser vide pour les désactiver.
        // Générer les clés UNE fois : php cron/vapid-keys.php, puis coller le résultat ici.
        'public_key'  => '',
        'private_key' => '',
        // Contact transmis aux services de notification (Google, Apple, Mozilla)
        'subject'     => 'mailto:votre@email.com',
    ],
    'mail' => [
        // Clé API Brevo (https://app.brevo.com > SMTP & API > Clés API).
        // Vide = les emails sont écrits dans storage/mail.log (pratique en local).
        'brevo_api_key' => '',
        // Expéditeur : l'adresse doit être validée dans Brevo (Expéditeurs & domaines)
        'from_email' => 'no-reply@example.com',
        'from_name'  => 'Mon Emploi du Temps',
    ],
    // Limites par compte (facultatif : valeurs par défaut ci-dessous)
    'quotas' => ['events' => 20000, 'tasks' => 5000, 'categories' => 200],
    // API : requêtes par minute et par clé (au-delà : erreur 429)
    'api' => ['rate_per_minute' => 120],
];
