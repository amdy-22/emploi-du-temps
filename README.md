# Mon Emploi du Temps (v2)

![Tests](https://github.com/amdy-22/emploi-du-temps/actions/workflows/tests.yml/badge.svg)

Application web de gestion d'emploi du temps personnel en **PHP natif + MySQL**, sans framework.
Toute personne qui a l'URL peut créer un compte. Chaque utilisateur ne voit que ses propres données.

## Aperçu

| Semaine | Mois |
|---|---|
| ![Vue semaine](docs/screenshots/semaine.png) | ![Vue mois](docs/screenshots/mois.png) |

| Statistiques | Mode sombre |
|---|---|
| ![Statistiques](docs/screenshots/statistiques.png) | ![Mode sombre](docs/screenshots/mode-sombre.png) |

<p align="center"><img src="docs/screenshots/mobile.png" alt="Version mobile" width="260"></p>

## Fonctionnalités

**Agenda**
- Vues **jour**, **semaine**, **mois** et **liste** (recherche, filtre par catégorie)
- **Glisser-déposer** dans les vues jour et semaine : déplacer un créneau (heure et jour), tirer son bord inférieur pour changer sa durée. Pour une série, on choisit « cette occurrence » ou « toute la série »
- **Créneaux récurrents** : chaque semaine, ou **une semaine sur 2, 3 ou 4** (semaines A/B)
- **Modifier ou supprimer une seule occurrence** d'une série, et pouvoir la **rétablir** comme le reste de la série
- **Créneaux sur plusieurs jours** ou qui **passent minuit** (garde de nuit, voyage), jusqu'à 14 jours
- **Alerte de conflit** quand un créneau en chevauche un autre, avec « Enregistrer quand même »
- **Catégories colorées**, résumé des heures planifiées
- **Impression / PDF** propre (A4 paysage, sur une page)
- **Export iCal (.ics)** de la semaine, à importer dans Google Agenda, Outlook ou l'agenda du téléphone
- **Copier la semaine** vers la suivante (créneaux ponctuels ; les séries se répètent déjà)
- **Export CSV** de la vue Liste (avec les filtres), à ouvrir dans Excel
- **Lien d'abonnement iCal** (Compte > Abonnement agenda) : Google Agenda, Outlook ou l'iPhone affichent l'emploi du temps et se mettent à jour tout seuls
- **Raccourcis clavier** : ← → pour changer de période, T pour aujourd'hui, Ctrl+Entrée pour enregistrer un créneau
- **Page 404** personnalisée

**Rappels, tâches, suivi**
- **Rappels** (5 min à 24 h avant) en **notification** sur le téléphone ou l'ordinateur et **par email**, envoyés par une tâche cron
- **Tâches** libres ou liées à une séance précise (« rendre le TP pour le cours de jeudi »), avec un badge sur le créneau
- **Statistiques** : heures par catégorie sur le mois, 8 dernières semaines, cette semaine contre la précédente, charge par jour
- **Import CSV / Excel (.xlsx)** avec aperçu et contrôle ligne par ligne avant validation, et un modèle à télécharger

**Comptes et confort**
- **Télécharger mes données** (Compte) : copie complète au format JSON
- **Vérification de l'email** à l'inscription, **mot de passe oublié** par email (Brevo)
- **Mode sombre** (automatique selon le téléphone ou l'ordinateur, ou au choix)
- **PWA** : installable sur le téléphone comme une appli, avec consultation hors ligne des pages déjà ouvertes
- **Espace admin** : statistiques d'usage, recherche de comptes, désactivation, vérification manuelle, suppression
- **API JSON** avec clés personnelles (pour une future appli mobile)
- **Adresses sans `.php`** (`/week`, `/event?id=3`...) quand le serveur le permet, avec repli automatique sur `.php` sinon

## Sécurité

- Mots de passe hachés (`password_hash`), requêtes préparées PDO partout, échappement HTML systématique
- Jeton CSRF sur tous les formulaires et les appels AJAX
- Chaque requête filtre sur `user_id` : impossible de lire, modifier, déplacer ou supprimer les données d'un autre compte (vérifié par les tests, y compris via l'API)
- Jetons email (vérification, réinitialisation) et clés API **stockés hachés**, à usage unique et limités dans le temps pour les jetons
- « Mot de passe oublié » ne révèle pas si une adresse a un compte
- Anti force brute (5 échecs en 15 min par email et IP)
- Compte désactivé : déconnecté immédiatement, clés API révoquées
- En-têtes de sécurité : `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`
- Cookie de session `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS. Les pages gardées pour le hors ligne sont effacées à la déconnexion
- `app/`, `config/`, `sql/`, `cron/`, `storage/` hors de la racine web, et bloqués par `.htaccess`
- Changer ou réinitialiser son mot de passe **déconnecte les autres appareils** ; bouton « Se déconnecter partout ailleurs » dans Compte
- Emails de réinitialisation et de confirmation limités **en base** : 1 par minute et 5 par heure vers une adresse, 20 par heure depuis une IP
- En-têtes `Content-Security-Policy` (aucun script hors des fichiers du site), `Strict-Transport-Security` en HTTPS (désactivable : `app.hsts`), version de PHP masquée
- Quotas par compte (20 000 créneaux, 5 000 tâches, 200 catégories ; réglables : `quotas`) et API limitée à 120 requêtes par minute et par clé (`api.rate_per_minute`)
- Fichiers Excel vérifiés avant lecture (taille décompressée, colonnes, lignes) ; mots de passe de 8 caractères à 72 octets
- Notifications : seuls les services des navigateurs (Google, Apple, Mozilla, Microsoft) sont acceptés comme adresse d'appareil, 10 appareils par compte, 5 s d'attente au plus
- Comptes impossibles à deviner : inscription, renvoi de confirmation et « mot de passe oublié » répondent pareil et dans le même temps ; connexion à temps constant
- Force brute répartie : après 30 échecs en une heure sur un compte, seules les IP d'où il s'est déjà connecté sont acceptées ; inscriptions limitées à 5 par heure et par IP
- Mots de passe courants, trop simples ou reprenant le nom ou l'email refusés ; mot de passe redemandé pour créer une clé API ou un lien d'agenda
- Derrière le proxy d'un hébergeur (AlwaysData), l'IP du visiteur et le HTTPS sont lus dans `X-Real-IP` / `X-Forwarded-Proto` (`app.trust_proxy`) ; vérification dans Admin > « Connexion vue par l'application »
- Administration : fiche complète de chaque compte en **lecture seule** (créneaux, tâches, appareils, accès, export JSON) ; chaque consultation est enregistrée un an et visible par l'utilisateur dans Compte
- Page **Vos données** (lien en pied de page) : ce qui est conservé, combien de temps, export et suppression ; adresse de contact facultative `app.contact_email`

## Installation

### Nouvelle installation
```bash
mysql -u root -p -e "CREATE DATABASE emploi_du_temps CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p emploi_du_temps < sql/schema.sql
```

### Mise à jour (toutes versions)
Après chaque `git pull` :
```bash
php cron/backup.php     # sauvegarde avant de toucher à la base
php cron/migrate.php    # applique seulement les sql/migration_vN.sql manquantes
```
`migrate.php` reconnaît la version d'une base installée avant son arrivée, puis note dans la table `schema_version` ce qui a été fait : on peut le relancer sans risque (« Base déjà à jour »). La page **Admin** affiche une alerte si la base est en retard sur le code.

Les fichiers `sql/migration_v2.sql` à `v6.sql` restent utilisables à la main (phpMyAdmin), chacun une seule fois et dans l'ordre. Depuis la v1, les comptes existants sont marqués comme vérifiés pour ne bloquer personne ; toutes les données sont conservées.

### Configuration
Copiez `config/config.example.php` en `config/config.php` et renseignez :
- `db` : accès MySQL
- `app.url` : adresse publique **sans slash final** (ex. `https://monedt.alwaysdata.net`). Elle sert aux liens des emails et aux rappels
- `mail.brevo_api_key` et `mail.from_email` : clé API Brevo et expéditeur validé dans Brevo. **Sans clé**, les emails sont écrits dans `storage/mail.log`, pratique en local pour cliquer les liens de vérification
- `app.require_email_verification` : `false` pour désactiver la vérification d'email
- `app.allowed_emails` : liste d'adresses autorisées pendant une phase de test (vide = tout le monde)

Le dossier `storage/` doit être accessible en écriture par PHP.

### Devenir administrateur
```sql
UPDATE users SET is_admin = 1 WHERE email = 'votre@email.com';
```
Le lien « Admin » apparaît alors dans le menu.

### Installer comme module de WinFiol (phase de test)
Voir le guide [docs/deploiement-winfiol.md](docs/deploiement-winfiol.md) : sous-dossier `/planning/`, base MySQL séparée, liste de testeurs.

### Lancer
- **Local, rapide** : `php -S localhost:8000 -t public public/router.php`, puis http://localhost:8000
  (n'oubliez pas `public/router.php` à la fin : c'est lui qui gère les adresses sans `.php`)
- **WAMP** : copier le dossier dans `www/`, puis ouvrir `http://localhost/emploi-du-temps/`.
  Pour les adresses sans `.php`, activez `rewrite_module` (icône WAMP > Apache > Modules)
- **AlwaysData / Apache** : faire pointer la racine du site sur `public/`. Le `.htaccess` gère les adresses sans `.php` et l'API
- **Nginx** : `try_files $uri $uri/ $uri.php?$query_string;` et `location /api/ { rewrite ^ /api.php last; }`

### Adresses sans .php : détection automatique
L'application détecte si la réécriture d'URL fonctionne (le `.htaccess` ou `router.php` le lui signalent) :
- **active** : liens propres (`/week`, `/event?id=3`), les anciennes adresses en `.php` sont redirigées ;
- **inactive** (`php -S` sans `router.php`, `rewrite_module` désactivé, `.htaccess` ignoré...) : l'application génère automatiquement des liens en `.php` (`/week.php`) et **tout fonctionne quand même**. L'API est alors à l'adresse `api.php/v1/...` au lieu de `api/v1/...`.

### Tâches planifiées (cron)
| Commande | Fréquence | Rôle |
| --- | --- | --- |
| `php cron/reminders.php` | toutes les 5 minutes | rappels (email + notification), nettoyage des journaux |
| `php cron/backup.php` | une fois par jour | sauvegarde de la base dans `storage/backups/` (14 gardées) |

La page **Admin** affiche le dernier passage de chacune.

### Sauvegarde et restauration
`php cron/backup.php` écrit un fichier `storage/backups/edt-AAAAMMJJ-HHMMSS.sql.gz` (sans dépendance à `mysqldump`). Pour restaurer :
```bash
gunzip -c storage/backups/edt-20261230-030000.sql.gz | mysql -h HOTE -u UTILISATEUR -p NOM_DE_LA_BASE
```
Faites un essai de restauration une fois, sur une base vide (`CREATE DATABASE essai ...`), pour être sûr que tout revient.

### Rappels (cron)
À lancer toutes les 5 minutes :
```
*/5 * * * * php /chemin/vers/emploi-du-temps/cron/reminders.php
```
Sur AlwaysData : *Avancé > Tâches planifiées*, type « Commande ». Un rappel n'est jamais envoyé deux fois. La page **Admin** affiche l'heure du dernier passage et une alerte rouge s'il date de plus de 15 minutes.

### Notifications (Web Push)
Les rappels arrivent aussi en notification, même application fermée. Sans dépendance : le chiffrement (RFC 8291)
et la signature VAPID (RFC 8292) sont faits en PHP avec OpenSSL.

1. Générez la paire de clés VAPID, **une seule fois** par installation :
   ```bash
   php cron/vapid-keys.php
   ```
2. Copiez le bloc `'push' => [...]` affiché dans `config/config.php`. La clé privée ne doit jamais être publiée ni changée : si elle change, tous les appareils doivent se réabonner.
3. Chaque utilisateur active les notifications dans **Compte > Notifications**, une fois par appareil, puis peut envoyer une notification de test.

Conditions : site en **HTTPS** ; PHP avec `openssl` et `curl`. Sur **iPhone** (iOS 16.4 ou plus), il faut d'abord ajouter l'application à l'écran d'accueil (Partager > « Sur l'écran d'accueil ») et l'ouvrir depuis l'icône. Les appareils désinstallés sont retirés automatiquement.

### Appli installable (PWA)
Le service worker exige le **HTTPS** (ou `localhost`). Sur Android/Chrome : menu > « Installer l'application ». Sur iPhone/Safari : Partager > « Sur l'écran d'accueil ».

## Tests

Des tests automatisés vérifient les fonctions sensibles : répétitions et semaines A/B, créneaux de nuit, placement côte à côte, lecture des imports CSV/Excel, export iCal, fonctions de dates. Ils n'ont besoin ni de base de données ni de PHPUnit :

```bash
php tests/run.php
```

**Tests de bout en bout** : l'application complète tourne sur une base de test, et plus d'une centaine de vérifications la parcourent comme un utilisateur (inscription, conflits, glisser-déposer, import, API, cloisonnement entre comptes, sessions, limites, journal, notifications chiffrées, toutes les pages) :

```bash
bash tests/e2e/run.sh
```

Prérequis : MariaDB ou MySQL, Python 3 avec `pip install cryptography`. La base de test `edt_e2e` est **effacée** à chaque lancement (jamais votre base) et la configuration de test est un fichier à part : votre `config/config.php` n'est pas touché. Options : `E2E_MYSQL="mysql -uroot -pMOTDEPASSE"`, `E2E_DB_USER`, `E2E_DB_PASS`, `E2E_PORT`.

Sur GitHub, les deux se lancent tout seuls à chaque push : tests unitaires sur PHP 8.1, 8.2 et 8.3, tests de bout en bout avec MariaDB (onglet **Actions**, fichier `.github/workflows/tests.yml`).

## Import CSV / Excel

Une ligne d'en-tête puis un créneau par ligne. Les colonnes sont reconnues sans tenir compte des accents ni des majuscules.

| Colonne | Obligatoire | Exemple |
|---|---|---|
| Titre | oui | Cours de 5G Core |
| Date | oui | 15/12/2026 ou 2026-12-15 (1re séance pour une série) |
| Début / Fin | oui | 08:00, 8h, 10h30 |
| Date de fin | non | pour un créneau sur plusieurs jours (une fin avant le début = lendemain) |
| Jours | non | Lun, Mer / lundi mercredi / 1,3 (rend le créneau récurrent) |
| Une semaine sur | non | 2 pour les semaines A/B |
| Jusqu'au | non | 30/06/2027 |
| Catégorie | non | créée si elle n'existe pas |
| Lieu (ou Salle), Notes, Rappel | non | Rappel en minutes : 5, 10, 15, 30, 60, 120, 1440 |

Le bouton « Télécharger le modèle » de la page Importer fournit un exemple complet. Les CSV enregistrés par Excel (séparateur `;`, encodage Windows) sont acceptés.

## API JSON

Créez une clé dans **Compte > Clés API** (affichée une seule fois), puis :
```bash
curl -H "Authorization: Bearer edt_xxx" https://monsite/api/v1/events?from=2026-12-14&to=2026-12-20
```

| Méthode | Route | Description |
|---|---|---|
| GET | `/api/v1/me` | utilisateur |
| GET | `/api/v1/categories` | catégories |
| GET | `/api/v1/events?from=&to=` | occurrences de la période (92 jours max) |
| GET / PUT / DELETE | `/api/v1/events/{id}` | un créneau ou une série |
| POST | `/api/v1/events` | créer |
| GET | `/api/v1/tasks?status=open\|done\|all` | tâches |
| POST | `/api/v1/tasks` | créer une tâche |
| PATCH / DELETE | `/api/v1/tasks/{id}` | `{"done": true}` ou supprimer |

Corps d'un créneau :
```json
{
  "title": "TP Réseaux", "start_date": "2026-12-15", "start_time": "14:00",
  "end_date": "2026-12-15", "end_time": "17:00", "category_id": 2, "location": "Labo 1",
  "reminder_minutes": 15,
  "recurrence": { "weekdays": [2], "interval": 2, "until": "2027-06-30" }
}
```
`recurrence: null` pour un créneau ponctuel. Erreurs : `401` clé invalide, `404` introuvable, `422` validation (`fields` détaille les champs).

## Structure

```
emploi-du-temps/
├── app/                   Code serveur (non accessible depuis le web)
│   ├── bootstrap.php      Config, session, en-têtes de sécurité
│   ├── db.php  helpers.php  layout.php
│   ├── auth.php           Comptes, jetons email, anti force brute, clés API
│   ├── events.php         Créneaux : récurrences, A/B, multi-jours, conflits, glisser-déposer
│   ├── tasks.php          Tâches
│   ├── mailer.php         Envoi via l'API Brevo
│   └── importer.php       Lecture CSV / XLSX
├── public/                Racine web
│   ├── week  day  month  list  event  tasks  stats  import  categories  account  admin
│   ├── register  login  logout  verify  forgot  reset
│   ├── ajax.php           Glisser-déposer
│   ├── api.php            API JSON
│   ├── router.php         Routeur du serveur de développement PHP
│   ├── manifest.webmanifest  sw.js  offline.html
│   └── assets/            style.css, app.js, icônes
├── cron/reminders.php     Rappels (notification + email)
├── cron/vapid-keys.php    Génère les clés des notifications
├── cron/migrate.php       Met la base à jour
├── cron/backup.php        Sauvegarde de la base
├── cron/push-test.php     Diagnostic des notifications
├── sql/schema.sql         Nouvelle installation
├── sql/migration_v2.sql   Mise à jour v1 -> v2
└── storage/               Journal des emails en local
```

## Modèle de données

- `events` : `recurrence` (`none`/`weekly`), `weekdays` (1 = lundi ... 7 = dimanche), `week_interval` (A/B), `end_offset_days` (nombre de jours entre le début et la fin), `reminder_minutes`, `parent_id` + `original_date` (occurrence modifiée individuellement)
- `event_exceptions` : dates retirées d'une série
- `tasks`, `user_tokens`, `api_tokens`, `reminder_log`, `login_attempts`

Les occurrences des séries sont calculées à l'affichage (`expand_rows()` dans `app/events.php`), rien n'est dupliqué en base.

## Licence

Projet sous licence MIT, voir le fichier [LICENSE](LICENSE).
