<?php
// Génère les clés VAPID des notifications (à faire UNE SEULE FOIS par installation) :
//   php cron/vapid-keys.php
// puis copier le bloc affiché dans config/config.php.
// Changer de clés plus tard désabonne tous les appareils : il faudra réactiver les notifications.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement.');
}
$GLOBALS['config'] = [];
require __DIR__ . '/../app/webpush.php';

[$key, $public] = p256_generate();
openssl_pkey_export($key, $pem);

echo "Ajoutez ce bloc dans config/config.php (au même niveau que 'db', 'app' et 'mail') :\n\n";
echo "    'push' => [\n";
echo "        'public_key'  => '" . b64url_encode($public) . "',\n";
echo "        'private_key' => \"" . str_replace("\n", '\n', trim($pem)) . "\",\n";
echo "        'subject'     => 'mailto:votre@email.com',\n";
echo "    ],\n\n";
echo "Gardez la clé privée secrète : config/config.php n'est pas versionné.\n";
