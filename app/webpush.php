<?php
declare(strict_types=1);

/**
 * Notifications Web Push, sans bibliothèque externe.
 *
 *  - RFC 8291 : chiffrement du message (ECDH P-256 + HKDF + AES-128-GCM, « aes128gcm »)
 *  - RFC 8292 : identification du serveur auprès du service de push (VAPID, jeton JWT ES256)
 *
 * Le navigateur fournit pour chaque appareil : une adresse (endpoint) chez Google, Apple ou
 * Mozilla, une clé publique (p256dh) et un secret (auth). Le serveur chiffre le message avec
 * ces clés et l'envoie à l'adresse ; seul l'appareil peut le déchiffrer.
 */

/** Début d'une clé publique P-256 au format DER (SubjectPublicKeyInfo), avant le point brut de 65 octets. */
const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

function b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64url_decode(string $data): string
{
    $data = strtr($data, '-_', '+/');
    return (string)base64_decode($data . str_repeat('=', (4 - strlen($data) % 4) % 4), true);
}

/** Clé publique brute (0x04 || X || Y, 65 octets) -> clé OpenSSL. */
function p256_public_key(string $raw)
{
    if (strlen($raw) !== 65 || $raw[0] !== "\x04") {
        throw new InvalidArgumentException('Clé publique P-256 invalide.');
    }
    $pem = "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode(hex2bin(P256_SPKI_PREFIX) . $raw), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
    $key = openssl_pkey_get_public($pem);
    if ($key === false) throw new InvalidArgumentException('Clé publique P-256 invalide.');
    return $key;
}

/** Nouvelle paire de clés P-256 : [clé privée OpenSSL, clé publique brute de 65 octets]. */
function p256_generate(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if ($key === false) throw new RuntimeException('Génération de clé EC impossible (extension openssl).');
    return [$key, p256_raw_public($key)];
}

function p256_raw_public($key): string
{
    $ec = openssl_pkey_get_details($key)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

/** HKDF-Expand pour une sortie de 32 octets maximum (un seul bloc). */
function hkdf_expand_one(string $prk, string $info, int $length): string
{
    return substr(hash_hmac('sha256', $info . "\x01", $prk, true), 0, $length);
}

/**
 * Chiffre un message pour un appareil (RFC 8291, encodage aes128gcm).
 * $serverKey et $salt ne servent qu'aux tests (valeurs aléatoires sinon).
 */
function webpush_encrypt(string $payload, string $uaPublic, string $authSecret, ?array $serverKey = null, ?string $salt = null): string
{
    [$asPrivate, $asPublic] = $serverKey ?? p256_generate();
    $salt ??= random_bytes(16);

    $shared = openssl_pkey_derive(p256_public_key($uaPublic), $asPrivate);
    if ($shared === false || strlen($shared) !== 32) throw new RuntimeException('Échange de clés ECDH impossible.');

    $prkKey = hash_hmac('sha256', $shared, $authSecret, true);
    $ikm = hkdf_expand_one($prkKey, "WebPush: info\0" . $uaPublic . $asPublic, 32);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $cek = hkdf_expand_one($prk, "Content-Encoding: aes128gcm\0", 16);
    $nonce = hkdf_expand_one($prk, "Content-Encoding: nonce\0", 12);

    $tag = '';
    $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($cipher === false) throw new RuntimeException('Chiffrement AES-GCM impossible.');

    // En-tête : sel (16) | taille d'enregistrement (4) | longueur de la clé (1) | clé publique du serveur (65)
    return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
}

/** Signature ECDSA DER (renvoyée par OpenSSL) -> format brut r || s de 64 octets (JWT ES256). */
function ecdsa_der_to_raw(string $der): string
{
    $pos = 2;                                            // 0x30 + longueur
    if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
    $parts = [];
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$pos + 1]);                      // 0x02 + longueur
        $int = substr($der, $pos + 2, $len);
        $parts[] = str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $len;
    }
    return $parts[0] . $parts[1];
}

/** Jeton VAPID (JWT ES256) pour un service de push donné. */
function vapid_jwt(string $audience, string $subject, $privateKey, int $ttl = 43200): string
{
    $header = b64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = b64url_encode(json_encode(['aud' => $audience, 'exp' => time() + $ttl, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
    if (!openssl_sign("$header.$claims", $der, $privateKey, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Signature VAPID impossible.');
    }
    return "$header.$claims." . b64url_encode(ecdsa_der_to_raw($der));
}

/* ======================================================================
   Configuration et envoi
   ====================================================================== */

function push_configured(): bool
{
    return config('push.public_key', '') !== '' && config('push.private_key', '') !== '';
}

function push_public_key(): string
{
    return (string)config('push.public_key', '');
}

/** Une adresse d'abonnement acceptable (https, pas une adresse locale : évite d'envoyer des requêtes dans le réseau interne). */
/**
 * Services de notification des navigateurs : ce sont les seules adresses qu'un navigateur
 * donne à PushManager.subscribe(). Tout autre hôte est refusé, ce qui empêche d'utiliser
 * le serveur pour joindre une machine interne (SSRF) ou un serveur volontairement lent.
 * Un hôte « .exemple.com » accepte aussi tous ses sous-domaines.
 */
const PUSH_MAX_DEVICES = 10;   // appareils abonnés par compte

const PUSH_HOSTS = [
    'fcm.googleapis.com',                 // Chrome, Edge sur Android, Samsung Internet, Opera
    'updates.push.services.mozilla.com',  // Firefox
    'push.services.mozilla.com',
    '.push.apple.com',                    // Safari (macOS, iPhone, iPad)
    '.notify.windows.com',                // Edge sur Windows
];

function push_endpoint_valid(string $endpoint): bool
{
    if (strlen($endpoint) > 2000 || preg_match('/[\s\\\\@]/', $endpoint)) return false;
    $p = parse_url($endpoint);
    if (!$p || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return false;
    if (config('push.allow_insecure_endpoints', false)) {
        // Tests uniquement : faux service de notification sur la machine
        return in_array($p['scheme'] ?? '', ['http', 'https'], true);
    }
    if (($p['scheme'] ?? '') !== 'https' || (isset($p['port']) && (int)$p['port'] !== 443)) return false;
    $host = strtolower($p['host']);
    foreach (array_merge(PUSH_HOSTS, (array)config('push.extra_hosts', [])) as $allowed) {
        $allowed = strtolower((string)$allowed);
        if ($allowed === '') continue;
        if ($allowed[0] === '.' ? str_ends_with($host, $allowed) && strlen($host) > strlen($allowed) : $host === $allowed) {
            return true;
        }
    }
    return false;
}


/**
 * Envoie une notification à un abonnement. Retourne le code HTTP du service de push
 * (201 = acceptée ; 404/410 = abonnement expiré ; 0 = erreur réseau).
 */
function webpush_send(array $sub, array $message, int $ttl = 3600, ?string &$response = null): int
{
    $privateKey = openssl_pkey_get_private((string)config('push.private_key'));
    if ($privateKey === false) throw new RuntimeException('Clé privée VAPID invalide (config push.private_key).');

    $p = parse_url($sub['endpoint']);
    $audience = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $jwt = vapid_jwt($audience, (string)config('push.subject', 'mailto:admin@example.com'), $privateKey);
    $body = webpush_encrypt(
        json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        b64url_decode($sub['p256dh']),
        b64url_decode($sub['auth'])
    );

    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,       // un service de notification répond vite :
        CURLOPT_TIMEOUT        => 5,       // on n'attend pas un serveur lent
        CURLOPT_FOLLOWLOCATION => false,   // pas de redirection vers une autre adresse
        CURLOPT_PROTOCOLS      => config('push.allow_insecure_endpoints', false) ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER     => [
            'Authorization: vapid t=' . $jwt . ', k=' . push_public_key(),
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: ' . $ttl,
            'Urgency: high',
        ],
        CURLOPT_POSTFIELDS     => $body,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $response = $res === false ? 'curl : ' . curl_error($ch) : trim((string)$res);
    curl_close($ch);
    return $code;
}

/**
 * Envoie une notification à tous les appareils d'un utilisateur.
 * Les abonnements expirés sont supprimés. Retourne le nombre d'appareils atteints.
 */
function push_to_user(int $uid, array $message): int
{
    if (!push_configured()) return 0;
    $st = db()->prepare('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT ' . PUSH_MAX_DEVICES);
    $st->execute([$uid]);
    $sent = 0;
    foreach ($st->fetchAll() as $sub) {
        // Abonnement enregistré avant la liste blanche, ou devenu invalide : retiré sans envoi
        if (!push_endpoint_valid($sub['endpoint'])) {
            db()->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$sub['id']]);
            continue;
        }
        try {
            $code = webpush_send($sub, $message, 3600, $response);
        } catch (Throwable $e) {
            app_log('push', 'Appareil #' . $sub['id'] . ' : ' . $e->getMessage());
            continue;
        }
        if ($code >= 200 && $code < 300) {
            $sent++;
            db()->prepare('UPDATE push_subscriptions SET last_used_at = NOW() WHERE id = ?')->execute([$sub['id']]);
        } elseif ($code === 404 || $code === 410) {
            db()->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$sub['id']]);
        } else {
            app_log('push', "Appareil #{$sub['id']} (" . parse_url($sub['endpoint'], PHP_URL_HOST) . ") : réponse HTTP $code " . mb_substr((string)$response, 0, 300));
        }
    }
    return $sent;
}
