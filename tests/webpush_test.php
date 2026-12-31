<?php
// Notifications Web Push : chiffrement (RFC 8291) et signature VAPID (RFC 8292)

/** Clé privée P-256 à partir de sa valeur brute (32 octets) et de sa clé publique (65 octets). */
function p256_private_from_raw(string $d, string $public)
{
    $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $public;
    $pem = "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    return openssl_pkey_get_private($pem);
}

/** Déchiffrement côté appareil, pour vérifier les messages (RFC 8291). */
function webpush_decrypt(string $body, $uaPrivate, string $uaPublic, string $auth): string
{
    $salt = substr($body, 0, 16);
    $idlen = ord($body[20]);
    $asPublic = substr($body, 21, $idlen);
    $data = substr($body, 21 + $idlen);
    $shared = openssl_pkey_derive(p256_public_key($asPublic), $uaPrivate);
    $ikm = hkdf_expand_one(hash_hmac('sha256', $shared, $auth, true), "WebPush: info\0" . $uaPublic . $asPublic, 32);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $plain = openssl_decrypt(substr($data, 0, -16), 'aes-128-gcm', hkdf_expand_one($prk, "Content-Encoding: aes128gcm\0", 16),
        OPENSSL_RAW_DATA, hkdf_expand_one($prk, "Content-Encoding: nonce\0", 12), substr($data, -16));
    if ($plain === false) throw new RuntimeException('déchiffrement impossible');
    return rtrim($plain, "\x02");
}

test('base64url : aller-retour sans + / ni =', function () {
    $raw = random_bytes(65);
    $enc = b64url_encode($raw);
    ok(!preg_match('/[+\/=]/', $enc), 'caractères interdits');
    eq($raw, b64url_decode($enc));
});

test('vecteur de test officiel de la RFC 8291 (annexe A)', function () {
    $asPublic = b64url_decode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
    $asPrivate = p256_private_from_raw(b64url_decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'), $asPublic);
    $body = webpush_encrypt(
        'When I grow up, I want to be a watermelon',
        b64url_decode('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
        b64url_decode('BTBZMqHH6r4Tts7J_aSIgg'),
        [$asPrivate, $asPublic],
        b64url_decode('DGv6ra1nlYgDCS1FRnbzlw')
    );
    eq('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
        b64url_encode($body));
});

test('un message chiffré est déchiffrable par l\'appareil, et lui seul', function () {
    [$uaPrivate, $uaPublic] = p256_generate();
    $auth = random_bytes(16);
    $msg = json_encode(['title' => 'Rappel : Cours 5G', 'body' => '08:00 – 10:00 · Salle B2'], JSON_UNESCAPED_UNICODE);
    $body = webpush_encrypt($msg, $uaPublic, $auth);
    eq($msg, webpush_decrypt($body, $uaPrivate, $uaPublic, $auth));
    [$other] = p256_generate();
    $failed = false;
    try { webpush_decrypt($body, $other, $uaPublic, $auth); } catch (RuntimeException $e) { $failed = true; }
    ok($failed, 'un autre appareil ne doit pas pouvoir lire le message');
});

test('chaque envoi est chiffré différemment (clé et sel aléatoires)', function () {
    [, $uaPublic] = p256_generate();
    $auth = random_bytes(16);
    ok(webpush_encrypt('x', $uaPublic, $auth) !== webpush_encrypt('x', $uaPublic, $auth));
});

test('jeton VAPID : en-tête, contenu et signature ES256 valides', function () {
    [$key, $public] = p256_generate();
    $jwt = vapid_jwt('https://fcm.googleapis.com', 'mailto:test@exemple.com', $key);
    [$h, $c, $sig] = explode('.', $jwt);
    eq(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(b64url_decode($h), true));
    $claims = json_decode(b64url_decode($c), true);
    eq('https://fcm.googleapis.com', $claims['aud']);
    ok($claims['exp'] > time() && $claims['exp'] <= time() + 86400, 'expiration entre maintenant et 24 h');
    $raw = b64url_decode($sig);
    eq(64, strlen($raw));
    // Reconversion r||s -> DER pour vérifier la signature avec OpenSSL
    $int = fn($b) => (ord(ltrim($b, "\0")[0] ?? "\0") & 0x80 ? "\0" : '') . ltrim($b, "\0");
    $r = $int(substr($raw, 0, 32)); $s = $int(substr($raw, 32));
    $der = "\x30" . chr(4 + strlen($r) + strlen($s)) . "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s)) . $s;
    eq(1, openssl_verify("$h.$c", $der, p256_public_key($public), OPENSSL_ALGO_SHA256));
});

test('adresses d\'abonnement : https public uniquement', function () {
    ok(push_endpoint_valid('https://fcm.googleapis.com/fcm/send/abc'));
    ok(push_endpoint_valid('https://web.push.apple.com/QWxhZGRpbg'));
    ok(!push_endpoint_valid('http://fcm.googleapis.com/fcm/send/abc'), 'http refusé');
    ok(!push_endpoint_valid('https://127.0.0.1/x'), 'adresse IP refusée');
    ok(!push_endpoint_valid('https://localhost/x'), 'localhost refusé');
    ok(!push_endpoint_valid('pas une url'), 'texte refusé');
});

test('liste blanche des services de notification (anti-SSRF)', function () {
    foreach (['https://fcm.googleapis.com/fcm/send/abc', 'https://updates.push.services.mozilla.com/wpush/v2/x',
              'https://web.push.apple.com/QWxh', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $ok) {
        ok(push_endpoint_valid($ok), $ok);
    }
    foreach (['https://2130706433/x', 'https://127.1/x', 'https://0x7f000001/x', 'https://[::1]/x', 'https://localtest.me/x',
              'https://169.254.169.254/latest', 'https://fcm.googleapis.com.evil.com/x', 'https://evilfcm.googleapis.com/x',
              'https://push.apple.com/x', 'https://fcm.googleapis.com:8443/x', 'https://user@fcm.googleapis.com/x',
              'https://evil.com\\@fcm.googleapis.com/x', 'https://fcm.googleapis.com/x y', 'http://fcm.googleapis.com/x'] as $bad) {
        ok(!push_endpoint_valid($bad), "refusé : $bad");
    }
    ok(!push_endpoint_valid('https://fcm.googleapis.com/' . str_repeat('a', 2100)), 'adresse trop longue');
});
