<?php
// Fonctions utilitaires : dates, heures, durées, URL

test('parse_time accepte HH:MM et HH:MM:SS', function () {
    eq('08:05', parse_time('08:05'));
    eq('23:59', parse_time('23:59:00'));
});

test('parse_time refuse les heures invalides', function () {
    eq(null, parse_time('24:00'));
    eq(null, parse_time('8h'));
    eq(null, parse_time(''));
});

test('parse_date refuse une date inexistante', function () {
    ok(parse_date('2026-02-28') !== null);
    eq(null, parse_date('2026-02-30'));
    eq(null, parse_date('15/12/2026'));
});

test('minutes et minutes_to_hm sont réciproques', function () {
    eq(510, minutes('08:30'));
    eq('08:30', minutes_to_hm(510));
    eq('23:59', minutes_to_hm(5000), 'borné à 23:59');
});

test('monday_of renvoie le lundi, même un dimanche', function () {
    eq('2026-12-14', monday_of(new DateTimeImmutable('2026-12-20'))->format('Y-m-d'));
    eq('2026-12-14', monday_of(new DateTimeImmutable('2026-12-14'))->format('Y-m-d'));
});

test('days_between compte les jours (négatif si à rebours)', function () {
    eq(1, days_between('2026-12-31', '2027-01-01'));
    eq(-7, days_between('2026-12-21', '2026-12-14'));
});

test('fmt_duration affiche les heures et minutes', function () {
    eq('1h30', fmt_duration(90));
    eq('2h', fmt_duration(120));
    eq('0h05', fmt_duration(5));
});

test('date_fr écrit la date en français', function () {
    eq('Jeudi 17 décembre 2026', date_fr(new DateTimeImmutable('2026-12-17')));
});

test('normalize_label ignore accents et majuscules', function () {
    eq('categorie', normalize_label('Catégorie'));
    eq('jusqu_au', normalize_label("Jusqu'au"));
});

test('text_on choisit un texte lisible sur la couleur de fond', function () {
    eq('#ffffff', text_on('#4f46e5'));
    eq('#111827', text_on('#fde68a'));
});

test('url ajoute .php seulement sans réécriture d\'URL', function () {
    unset($_SERVER['CLEAN_URLS']);
    eq('week.php?date=2026-12-14', url('week?date=2026-12-14'));
    eq('account.php#api', url('account#api'));
    eq('?date=x', url('?date=x'), 'un lien relatif ne change pas');
    $_SERVER['CLEAN_URLS'] = '1';
    eq('week?date=2026-12-14', url('week?date=2026-12-14'));
    unset($_SERVER['CLEAN_URLS']);
});

test('text_on garde un contraste WCAG d\'au moins 4,5 sur les couleurs par défaut', function () {
    foreach (['#4f46e5', '#0891b2', '#d97706', '#16a34a', '#db2777', '#64748b', '#facc15', '#7c3aed', '#dc2626', '#0d9488'] as $c) {
        eq(true, contrast_ratio($c, text_on($c)) >= 4.5, "contraste insuffisant sur $c");
    }
    eq(21.0, round(contrast_ratio('#000000', '#ffffff'), 1));
});

test('password_problem : 8 caractères minimum, 72 octets maximum', function () {
    eq(true, password_problem('court') !== null);
    eq(null, password_problem('secret123'));
    eq(null, password_problem(substr(str_repeat('Kq7#mZ2p', 9), 0, 72)));
    eq(true, password_problem(substr(str_repeat('Kq7#mZ2p', 10), 0, 73)) !== null);
    eq(true, password_problem(str_repeat('é', 37)) !== null, '37 « é » = 74 octets');
    eq(true, password_problem(['tableau']) !== null);
});

test('sql_statements découpe un fichier de migration', function () {
    $sql = "-- commentaire ; avec point-virgule\nALTER TABLE a ADD b INT;\n\nCREATE TABLE c (\n  id INT -- fin\n);\nUPDATE d SET e = 'x;y' WHERE 1;";
    $s = sql_statements($sql);
    eq(3, count($s));
    eq('ALTER TABLE a ADD b INT', $s[0]);
    eq(true, str_starts_with($s[1], 'CREATE TABLE c ('));
});

test('proxy de l\'hébergeur : IP et HTTPS lus seulement depuis une adresse privée', function () {
    $saved = [$_SERVER, $GLOBALS['config']['app']['trust_proxy'] ?? null];
    $GLOBALS['config']['app']['trust_proxy'] = 'auto';
    $_SERVER = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_REAL_IP' => '197.234.1.2', 'HTTP_X_FORWARDED_PROTO' => 'https'];
    eq('197.234.1.2', client_ip());
    eq(true, request_is_https());
    $_SERVER = ['REMOTE_ADDR' => '41.85.10.10', 'HTTP_X_REAL_IP' => '1.2.3.4', 'HTTP_X_FORWARDED_PROTO' => 'https'];
    eq('41.85.10.10', client_ip(), 'en-têtes falsifiés depuis Internet ignorés');
    eq(false, request_is_https());
    $_SERVER = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 197.234.1.2'];
    eq('197.234.1.2', client_ip(), 'X-Forwarded-For : la dernière adresse, ajoutée par le proxy');
    $GLOBALS['config']['app']['trust_proxy'] = false;
    $_SERVER = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_REAL_IP' => '197.234.1.2'];
    eq('10.0.0.5', client_ip());
    [$_SERVER, $GLOBALS['config']['app']['trust_proxy']] = $saved;
});

test('password_problem : mots de passe courants, trop simples ou personnels refusés', function () {
    foreach (['password', 'Azerty123', '12345678', 'motdepasse', 'iloveyou', 'aaaaaaaa', 'abababab', '11112222'] as $p) {
        eq(true, password_problem($p) !== null, "refusé : $p");
    }
    eq(true, password_problem('alexandre2026', 'alexandre@test.bj') !== null, 'reprend l\'adresse email');
    eq(true, password_problem('MoussaBenin!', 'x@y.bj', 'Moussa') !== null, 'reprend le nom');
    eq(null, password_problem('Tamarin-Vert-42', 'alex@test.bj', 'Alex'));
});
