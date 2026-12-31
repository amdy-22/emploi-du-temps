<?php
declare(strict_types=1);

/**
 * Envoie un email via l'API Brevo. Sans clé API configurée, l'email est écrit
 * dans storage/mail.log (pratique en local pour récupérer les liens).
 */
function send_mail(string $toEmail, string $toName, string $subject, string $html, string $text): bool
{
    // Sans app.url, les liens des emails dépendraient de l'en-tête Host, choisi par le visiteur
    if (trim((string)config('app.url', '')) === '') {
        app_log('email', "Envoi refusé : app.url est vide dans config/config.php (liens d'email impossibles à construire sans risque).");
        return false;
    }
    $key = (string)config('mail.brevo_api_key', '');
    if ($key === '') {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $log = sprintf("==== %s ====\nÀ : %s <%s>\nObjet : %s\n\n%s\n\n", date('Y-m-d H:i:s'), $toName, $toEmail, $subject, $text);
        return file_put_contents($dir . '/mail.log', $log, FILE_APPEND | LOCK_EX) !== false;
    }

    $payload = [
        'sender'      => ['email' => config('mail.from_email'), 'name' => config('mail.from_name', app_name())],
        'to'          => [['email' => $toEmail, 'name' => $toName]],
        'subject'     => $subject,
        'htmlContent' => $html,
        'textContent' => $text,
    ];
    // Adresse de l'API (modifiable pour les tests de bout en bout)
    $ch = curl_init((string)config('mail.brevo_endpoint', 'https://api.brevo.com/v3/smtp/email'));
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($code < 200 || $code >= 300) {
        // L'adresse est masquée en partie dans le journal (a***@domaine)
        $to = preg_replace('/^(.).*(@.*)$/', '$1***$2', $toEmail);
        app_log('email', "Échec d'envoi à $to (« $subject ») : " . ($code ? "HTTP $code " . (is_string($res) ? $res : '') : "réseau : $err"));
        return false;
    }
    return true;
}

/** Gabarit HTML simple et compatible clients mail. */
function mail_layout(string $title, string $bodyHtml, ?string $buttonUrl = null, ?string $buttonLabel = null): string
{
    $btn = $buttonUrl
        ? '<p style="margin:28px 0"><a href="' . e($buttonUrl) . '" style="background:#4f46e5;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block">' . e($buttonLabel) . '</a></p>'
          . '<p style="color:#6b7280;font-size:13px">Si le bouton ne fonctionne pas, copiez ce lien :<br><span style="word-break:break-all">' . e($buttonUrl) . '</span></p>'
        : '';
    return '<!DOCTYPE html><html lang="fr"><body style="margin:0;background:#f5f6fa;font-family:Arial,Helvetica,sans-serif;color:#1f2937">'
        . '<div style="max-width:520px;margin:0 auto;padding:32px 20px">'
        . '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:28px">'
        . '<p style="margin:0 0 18px;font-weight:700;color:#4f46e5">' . e(app_name()) . '</p>'
        . '<h1 style="font-size:20px;margin:0 0 14px">' . e($title) . '</h1>'
        . $bodyHtml . $btn
        . '</div></div></body></html>';
}
