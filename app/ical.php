<?php
declare(strict_types=1);

/**
 * Génération de fichiers iCalendar (.ics, RFC 5545), lisibles par Google Agenda,
 * Outlook, l'agenda de l'iPhone, etc. Chaque occurrence devient un VEVENT.
 */

/** Échappe un texte iCalendar (\ ; , et retours à la ligne). */
function ical_text(string $s): string
{
    return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ["\\\\", '\;', '\,', '\n', '\n', '\n'], $s);
}

/** Replie les lignes de plus de 75 octets (sans couper un caractère UTF-8). */
function ical_fold(string $line): string
{
    $out = '';
    while (strlen($line) > 75) {
        $cut = 75;
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--;
        $out .= substr($line, 0, $cut) . "\r\n ";
        $line = substr($line, $cut);
    }
    return $out . $line;
}

function ical_utc(DateTimeImmutable $d): string
{
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
}

/** Construit le calendrier à partir d'occurrences (voir occurrences_between()). */
function build_ical(array $occs, string $calName): string
{
    $host = parse_url(app_url(), PHP_URL_HOST) ?: 'localhost';
    $now = ical_utc(new DateTimeImmutable());
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//' . ical_text(app_name()) . '//FR',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . ical_text($calName),
        'X-WR-TIMEZONE:' . date_default_timezone_get(),
    ];
    foreach ($occs as $o) {
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:' . $o['id'] . '-' . $o['occ_date'] . '@' . $host;
        $lines[] = 'DTSTAMP:' . $now;
        $lines[] = 'DTSTART:' . ical_utc($o['start_dt']);
        $lines[] = 'DTEND:' . ical_utc($o['end_dt']);
        $lines[] = 'SUMMARY:' . ical_text($o['title']);
        if ($o['location']) $lines[] = 'LOCATION:' . ical_text($o['location']);
        if ($o['notes']) $lines[] = 'DESCRIPTION:' . ical_text($o['notes']);
        if (!empty($o['category_name'])) $lines[] = 'CATEGORIES:' . ical_text($o['category_name']);
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('ical_fold', $lines)) . "\r\n";
}
