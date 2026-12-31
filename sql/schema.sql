-- Schéma complet de "Mon Emploi du Temps" pour une NOUVELLE installation.
-- Base déjà installée ? Utilisez plutôt sql/migration_v2.sql puis sql/migration_v3.sql.
--
-- Ce fichier crée les tables dans la base choisie, quel que soit son nom
-- (pratique chez un hébergeur qui impose le nom, comme AlwaysData) :
--   1. créer la base (en utf8mb4), par exemple :
--        mysql -u root -p -e "CREATE DATABASE emploi_du_temps CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
--   2. importer ce fichier dans cette base :
--        mysql -u root -p emploi_du_temps < sql/schema.sql
--      ou phpMyAdmin : sélectionner la base, onglet Importer.

CREATE TABLE IF NOT EXISTS users (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name              VARCHAR(100) NOT NULL,
  email             VARCHAR(190) NOT NULL,
  password_hash     VARCHAR(255) NOT NULL,
  week_start_hour   TINYINT UNSIGNED NOT NULL DEFAULT 7,
  week_end_hour     TINYINT UNSIGNED NOT NULL DEFAULT 21,
  email_verified_at DATETIME NULL,
  is_admin          TINYINT(1) NOT NULL DEFAULT 0,
  disabled_at       DATETIME NULL,
  last_login_at     DATETIME NULL,
  ical_token_hash   CHAR(64) NULL,
  session_version   INT UNSIGNED NOT NULL DEFAULT 0,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_ical (ical_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id  INT UNSIGNED NOT NULL,
  name     VARCHAR(60) NOT NULL,
  color    CHAR(7) NOT NULL DEFAULT '#4f46e5',
  UNIQUE KEY uq_cat_user_name (user_id, name),
  CONSTRAINT fk_cat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Créneau ponctuel (recurrence = 'none') ou hebdomadaire (recurrence = 'weekly').
--  - weekdays       : jours de répétition, 1 = lundi ... 7 = dimanche
--  - week_interval  : 1 = chaque semaine, 2 = une semaine sur deux (semaines A/B)...
--  - end_offset_days: 0 = finit le même jour, 1 = finit le lendemain (passe minuit)...
--  - parent_id / original_date : occurrence d'une série modifiée individuellement
CREATE TABLE IF NOT EXISTS events (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  category_id      INT UNSIGNED NULL,
  parent_id        INT UNSIGNED NULL,
  original_date    DATE NULL,
  title            VARCHAR(150) NOT NULL,
  location         VARCHAR(150) NULL,
  notes            TEXT NULL,
  start_date       DATE NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  end_offset_days  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  recurrence       ENUM('none','weekly') NOT NULL DEFAULT 'none',
  weekdays         VARCHAR(13) NULL,
  week_interval    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  repeat_until     DATE NULL,
  reminder_minutes SMALLINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_events_user_date (user_id, start_date),
  KEY idx_events_reminder (reminder_minutes),
  CONSTRAINT fk_ev_user   FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ev_cat    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_ev_parent FOREIGN KEY (parent_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Occurrences retirées d'une série (supprimées ou modifiées individuellement)
CREATE TABLE IF NOT EXISTS event_exceptions (
  event_id       INT UNSIGNED NOT NULL,
  exception_date DATE NOT NULL,
  PRIMARY KEY (event_id, exception_date),
  CONSTRAINT fk_exc_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tâches, éventuellement liées à un créneau (et à une date précise pour une série)
CREATE TABLE IF NOT EXISTS tasks (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  event_id   INT UNSIGNED NULL,
  occ_date   DATE NULL,
  title      VARCHAR(200) NOT NULL,
  due_date   DATE NULL,
  done_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tasks_user (user_id, done_at, due_date),
  KEY idx_tasks_event (event_id, occ_date),
  CONSTRAINT fk_task_user  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_task_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jetons envoyés par email (vérification d'adresse, mot de passe oublié). Seul le hash est stocké.
CREATE TABLE IF NOT EXISTS user_tokens (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  type       ENUM('verify','reset') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_token_hash (token_hash),
  KEY idx_tokens_user (user_id, type),
  CONSTRAINT fk_tok_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Clés d'accès à l'API JSON. Seul le hash est stocké.
CREATE TABLE IF NOT EXISTS api_tokens (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  name         VARCHAR(60) NOT NULL,
  token_hash   CHAR(64) NOT NULL,
  last_used_at DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_api_hash (token_hash),
  CONSTRAINT fk_api_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Appareils abonnés aux notifications (Web Push). Un utilisateur peut en avoir plusieurs.
CREATE TABLE IF NOT EXISTS push_subscriptions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  endpoint      TEXT NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh        VARCHAR(120) NOT NULL,
  auth          VARCHAR(60) NOT NULL,
  user_agent    VARCHAR(255) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at  DATETIME NULL,
  UNIQUE KEY uq_push_endpoint (endpoint_hash),
  KEY idx_push_user (user_id),
  CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rappels déjà envoyés (évite les doublons quand la tâche cron repasse)
CREATE TABLE IF NOT EXISTS reminder_log (
  event_id INT UNSIGNED NOT NULL,
  occ_date DATE NOT NULL,
  sent_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id, occ_date),
  CONSTRAINT fk_rem_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limitation des tentatives de connexion (anti force brute)
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(190) NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempts (email, attempted_at),
  KEY idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_throttle (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind    VARCHAR(20) NOT NULL,
  email   VARCHAR(190) NOT NULL,
  ip      VARCHAR(45) NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_throttle_email (kind, email, sent_at),
  KEY idx_throttle_ip (ip, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_state (
  name       VARCHAR(50) PRIMARY KEY,
  value      VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_rate (
  token_id     INT UNSIGNED NOT NULL,
  window_start DATETIME NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (token_id, window_start),
  CONSTRAINT fk_rate_token FOREIGN KEY (token_id) REFERENCES api_tokens(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  level      VARCHAR(10) NOT NULL DEFAULT 'error',
  source     VARCHAR(30) NOT NULL,
  message    VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IP d'où chaque compte s'est déjà connecté (empreintes), autorisées même pendant une attaque
CREATE TABLE IF NOT EXISTS login_known_ips (
  user_id INT UNSIGNED NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  last_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, ip_hash),
  CONSTRAINT fk_known_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Consultations d'un compte par l'administration (visibles par l'utilisateur dans Compte)
CREATE TABLE IF NOT EXISTS admin_views (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id  INT UNSIGNED NULL,
  user_id   INT UNSIGNED NOT NULL,
  viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_views_user (user_id, viewed_at),
  CONSTRAINT fk_views_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_views_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi des migrations (php cron/migrate.php)
CREATE TABLE IF NOT EXISTS schema_version (
  version    INT UNSIGNED PRIMARY KEY,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Version du schéma ci-dessus : à augmenter avec chaque nouveau sql/migration_vN.sql
INSERT IGNORE INTO schema_version (version) VALUES (8);
