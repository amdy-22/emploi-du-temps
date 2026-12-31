# Installer l'emploi du temps sous WinFiol (phase de test)

L'emploi du temps tourne comme une **application à part**, dans un sous-dossier du site WinFiol
(par exemple `https://winfiol.alwaysdata.net/planning/`), avec :

- **ses propres comptes** : les testeurs créent un compte, sans lien avec leur compte WinFiol ;
- **sa propre base MySQL**, séparée de la base PostgreSQL de WinFiol ;
- **une liste de testeurs** : seules les adresses autorisées peuvent s'inscrire et se connecter.

WinFiol n'est pas modifié, à part un lien dans son menu (étape 7).

> Ce guide vise l'hébergement **AlwaysData**, qui fournit MySQL. Sur Render, il n'y a pas de MySQL
> managé : faites les tests sur AlwaysData.

## 1. Créer la base MySQL

Dans l'administration AlwaysData : **Bases de données > MySQL > Ajouter une base**.

- Nom : par exemple `winfiol_edt` (AlwaysData ajoute le préfixe du compte).
- Créez aussi un utilisateur MySQL avec les droits sur cette base et notez son mot de passe.
- L'hôte est indiqué sur la même page, de la forme `mysql-winfiol.alwaysdata.net`.

## 2. Déposer le code

En SSH (comme pour WinFiol), dans le dossier du site WinFiol :

```bash
cd ~/www            # le dossier racine du site WinFiol, à adapter
git clone https://github.com/amdy-22/emploi-du-temps.git planning
```

Pour mettre à jour plus tard : `cd ~/www/planning && git pull`.

## 3. Créer les tables

```bash
mysql -h mysql-winfiol.alwaysdata.net -u winfiol_edt_user -p winfiol_edt < planning/sql/schema.sql
```

Ou dans phpMyAdmin : sélectionnez la base, onglet **Importer**, fichier `sql/schema.sql`.

Base créée avant une mise à jour ? Après chaque `git pull`, depuis le dossier du module :

```bash
cd ~/www/planning
php cron/backup.php     # sauvegarde d'abord
php cron/migrate.php    # applique seulement les migrations manquantes
```

Ensuite, ouvrez la page **Admin** : l'encadré « Connexion vue par l'application » doit afficher votre vraie adresse IP et « HTTPS : oui ». S'il signale un réglage à corriger, l'adresse du proxy d'AlwaysData n'est pas reconnue : copiez l'adresse « connexion reçue de » affichée et mettez-la dans `'trust_proxy' => ['cette.adresse']` (partie `'app'` de `config/config.php`).

L'application envoie l'en-tête HSTS en HTTPS : il vaut pour tout `winfiol.alwaysdata.net`, WinFiol compris, que le navigateur ouvrira toujours en HTTPS. Pour l'éviter, mettez `'hsts' => false` dans la partie `'app'` de `config/config.php`.

## 4. Configurer

```bash
cd ~/www/planning
cp config/config.example.php config/config.php
nano config/config.php
```

À renseigner :

```php
'db' => [
    'host' => 'mysql-winfiol.alwaysdata.net',
    'port' => 3306,
    'name' => 'winfiol_edt',
    'user' => 'winfiol_edt_user',
    'pass' => '********',
    'charset' => 'utf8mb4',
],
'app' => [
    'name'     => 'Emploi du temps (test)',
    'timezone' => 'Africa/Porto-Novo',
    'url'      => 'https://winfiol.alwaysdata.net/planning',   // voir l'étape 5
    'allowed_emails' => [                                      // les testeurs
        'alexamdy22@gmail.com',
        'collegue@exemple.com',
    ],
    'registration_open' => true,
    'require_email_verification' => true,
    'debug' => false,
],
'mail' => [
    'brevo_api_key' => '...',             // la même clé que pour vos autres projets, si vous le souhaitez
    'from_email'    => 'no-reply@...',    // adresse validée dans Brevo
    'from_name'     => 'Emploi du temps',
],
'push' => [ /* collez ici le bloc donné par : php cron/vapid-keys.php (étape 6) */ ],
```

`config/config.php` n'est pas versionné (il est dans `.gitignore`) : vos mots de passe ne partent pas sur GitHub.

Le dossier `storage/` doit être accessible en écriture : `chmod 775 storage`.

## 5. L'adresse du module

Deux possibilités :

**A. Recommandée : une adresse dédiée.** Dans AlwaysData, **Web > Sites > Ajouter un site** :
- adresse : `winfiol.alwaysdata.net/planning`
- type : PHP, **répertoire racine** : `www/planning/public`

L'emploi du temps est alors à `https://winfiol.alwaysdata.net/planning/`. Dans la config :
`'url' => 'https://winfiol.alwaysdata.net/planning'`.

**B. Sans rien configurer.** Le dossier `planning/` est servi par le site WinFiol. Le fichier
`.htaccess` du projet redirige `/planning/` vers `/planning/public/` et bloque les dossiers sensibles
(`app/`, `config/`, `sql/`...). Dans la config : `'url' => 'https://winfiol.alwaysdata.net/planning/public'`.

**Le `.htaccess` de WinFiol.** Normalement, rien à faire : dans `planning/`, le `.htaccess` du module
prend le relais sur celui de WinFiol (testé avec un WinFiol qui envoie toutes les adresses vers son
`index.php`). Si toutefois une page de `/planning/` affiche WinFiol au lieu de l'emploi du temps
(règles placées dans la configuration Apache plutôt que dans un `.htaccess`, par exemple), ajoutez
juste après `RewriteEngine On`, dans le `.htaccess` à la racine de WinFiol :

```apache
# Le module emploi du temps est une application à part
RewriteRule ^planning(/|$) - [L]
```

## 6. Les rappels : notifications et email

**Les clés des notifications**, une seule fois :

```bash
cd ~/www/planning
php cron/vapid-keys.php
```

Copiez le bloc `'push' => [...]` affiché à la place de la ligne `'push'` de `config/config.php`.
Ne régénérez pas ces clés ensuite : les appareils déjà abonnés ne recevraient plus rien.

**Les tâches planifiées** : AlwaysData, **Avancé > Tâches planifiées > Ajouter**, type **Commande** :

| Commande | Fréquence |
| --- | --- |
| `php ~/www/planning/cron/reminders.php` | toutes les 5 minutes |
| `php ~/www/planning/cron/backup.php` | une fois par jour (la nuit) |

La page Admin du module affiche le dernier passage de chacune.

Chaque testeur active ensuite les notifications dans **Compte > Notifications** sur chacun de ses appareils.
Sur iPhone, il faut d'abord ajouter le site à l'écran d'accueil et l'ouvrir depuis l'icône.

## 7. Le lien dans le menu WinFiol

Dans le fichier du menu de WinFiol, ajoutez un lien. Pour ne le montrer qu'aux testeurs, comparez l'email
de l'utilisateur WinFiol connecté (adaptez `$_SESSION['email']` au nom réellement utilisé par WinFiol) :

```php
<?php
$testeursEdt = ['alexamdy22@gmail.com', 'collegue@exemple.com'];
if (in_array(strtolower($_SESSION['email'] ?? ''), $testeursEdt, true)): ?>
  <a href="/planning/" target="_blank" rel="noopener">Emploi du temps (test)</a>
<?php endif; ?>
```

Le lien ne fait que guider : la vraie protection est la liste `allowed_emails` de l'emploi du temps.

## 8. Vérifier

- [ ] `https://winfiol.alwaysdata.net/planning/` affiche la connexion, et la page d'inscription le bandeau « Phase de test »
- [ ] Une adresse **hors liste** ne peut ni s'inscrire ni se connecter
- [ ] Un testeur reçoit l'email de confirmation, l'active, et arrive sur sa semaine
- [ ] `https://winfiol.alwaysdata.net/planning/config/config.php` est inaccessible (**403** avec l'option B, **404** avec l'option A, où ce dossier est hors du site)
- [ ] WinFiol fonctionne toujours normalement (connexion, génération de scripts)
- [ ] Se connecter à WinFiol puis à l'emploi du temps : les deux sessions restent indépendantes
- [ ] Sur téléphone : barre d'onglets en bas, page Agenda et mini-calendrier
- [ ] Compte > Notifications : « Activer », puis « Tester » fait apparaître une notification
- [ ] Un créneau avec rappel 15 min, créé 10 min à l'avance : notification et email arrivent au passage du cron

## Fin de la phase de test

- **Ouvrir à tous** : videz la liste, `'allowed_emails' => []`.
- **Retirer un testeur** : enlevez son adresse ; il est déconnecté à sa page suivante.
- **Arrêter le test** : retirez le lien du menu WinFiol, puis supprimez le dossier `planning/` et la base `winfiol_edt`.
