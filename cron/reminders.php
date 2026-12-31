<?php
// Envoi des rappels par email. À lancer toutes les 5 minutes par une tâche planifiée :
//   */5 * * * * php /chemin/vers/emploi-du-temps/cron/reminders.php
// (AlwaysData : Avancé > Tâches planifiées, type "Commande")
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement.');
}
require __DIR__ . '/../app/bootstrap.php';

$now = new DateTimeImmutable();
$today = $now->format('Y-m-d');
// Le plus long rappel est de 24 h : on regarde les occurrences des 2 prochains jours
$horizon = $now->modify('+2 days')->format('Y-m-d');

$rows = load_event_rows(
    'e.reminder_minutes IS NOT NULL AND EXISTS (SELECT 1 FROM users u WHERE u.id = e.user_id AND u.disabled_at IS NULL)',
    [], $today, $horizon
);
$occs = expand_rows($rows, $today, $horizon);

$users = [];
$sent = 0;
$notified = 0;
foreach ($occs as $o) {
    if ($o['start_dt'] <= $now) continue;                                // déjà commencé
    $remindAt = $o['start_dt']->modify('-' . (int)$o['reminder_minutes'] . ' minutes');
    if ($remindAt > $now) continue;                                      // pas encore l'heure

    // Réserve l'envoi (la clé primaire empêche les doublons si deux crons se chevauchent)
    $st = db()->prepare('INSERT IGNORE INTO reminder_log (event_id, occ_date) VALUES (?, ?)');
    $st->execute([$o['id'], $o['occ_date']]);
    if ($st->rowCount() === 0) continue;

    $uid = (int)$o['user_id'];
    if (!isset($users[$uid])) {
        $su = db()->prepare('SELECT name, email FROM users WHERE id = ?');
        $su->execute([$uid]);
        $users[$uid] = $su->fetch();
    }
    $u = $users[$uid];
    if (!$u || !email_allowed($u['email'])) continue;

    $when = date_fr($o['start_dt']) . ', ' . occ_time_label($o);
    $url = app_url('event?id=' . $o['id'] . '&occ=' . $o['occ_date']);
    $details = '<p style="font-size:16px"><strong>' . e($o['title']) . '</strong><br>' . e($when)
        . ($o['location'] ? '<br>📍 ' . e($o['location']) : '') . '</p>'
        . ($o['notes'] ? '<p style="color:#6b7280">' . nl2br(e($o['notes'])) . '</p>' : '');
    $html = mail_layout('Rappel : ' . $o['title'], $details, $url, 'Voir le créneau');
    $text = "Rappel : {$o['title']}\n$when" . ($o['location'] ? "\nLieu : {$o['location']}" : '') . "\n\n$url\n";

    // 1. Notification sur les appareils abonnés (téléphone, ordinateur)
    $minutesLeft = max(1, (int)round(($o['start_dt']->getTimestamp() - $now->getTimestamp()) / 60));
    $pushed = push_to_user($uid, [
        'title' => $o['title'],
        'body'  => ($minutesLeft <= 90 ? 'Dans ' . duration_label($minutesLeft) . ' · ' : '') . occ_time_label($o)
                 . ($o['location'] ? ' · ' . $o['location'] : ''),
        'url'   => $url,
        'tag'   => 'rappel-' . $o['id'] . '-' . $o['occ_date'],
    ]);
    $notified += $pushed;

    // 2. Email
    $mailed = send_mail($u['email'], $u['name'], 'Rappel : ' . $o['title'] . ' à ' . $o['start_dt']->format('H:i'), $html, $text);
    if ($mailed) $sent++;

    if (!$pushed && !$mailed) {
        // Rien n'est parti : on libère la réservation pour réessayer au prochain passage
        db()->prepare('DELETE FROM reminder_log WHERE event_id = ? AND occ_date = ?')->execute([$o['id'], $o['occ_date']]);
    }
}

// Nettoyage des journaux
db()->exec('DELETE FROM reminder_log WHERE occ_date < CURDATE() - INTERVAL 7 DAY');
db()->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
try {
    db()->exec('DELETE FROM email_throttle WHERE sent_at < NOW() - INTERVAL 1 DAY');
    db()->exec('DELETE FROM app_log WHERE created_at < NOW() - INTERVAL 30 DAY');
    db()->exec('DELETE FROM login_known_ips WHERE last_at < NOW() - INTERVAL 90 DAY');
    db()->exec('DELETE FROM admin_views WHERE viewed_at < NOW() - INTERVAL 1 YEAR');
} catch (PDOException) {
    // migration v6 pas encore faite
}

$summary = "$sent email(s) de rappel, $notified notification(s)";
// Trace du passage, affichée dans l'administration : on voit tout de suite si le cron s'est arrêté
db()->prepare('INSERT INTO app_state (name, value, updated_at) VALUES (?, ?, NOW())
               ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = NOW()')
    ->execute(['cron_reminders', $summary]);

echo date('Y-m-d H:i:s') . " : $summary\n";
