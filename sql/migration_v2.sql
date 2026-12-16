-- Migration v1 -> v2 (à exécuter UNE SEULE FOIS sur une base déjà installée).
-- Faites une sauvegarde avant (phpMyAdmin > Exporter).
-- Utilisation : mysql -u root -p emploi_du_temps < sql/migration_v2.sql

ALTER TABLE users
  ADD COLUMN email_verified_at DATETIME NULL AFTER week_end_hour,
  ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER email_verified_at,
  ADD COLUMN disabled_at DATETIME NULL AFTER is_admin,
  ADD COLUMN last_login_at DATETIME NULL AFTER disabled_at;

-- Les comptes existants sont considérés comme vérifiés (pour ne bloquer personne)
UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL;

ALTER TABLE events
  ADD COLUMN parent_id INT UNSIGNED NULL AFTER category_id,
  ADD COLUMN original_date DATE NULL AFTER parent_id,
  ADD COLUMN end_offset_days TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER end_time,
  ADD COLUMN week_interval TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER weekdays,
  ADD COLUMN reminder_minutes SMALLINT UNSIGNED NULL AFTER repeat_until,
  ADD KEY idx_events_reminder (reminder_minutes),
  ADD CONSTRAINT fk_ev_parent FOREIGN KEY (parent_id) REFERENCES events(id) ON DELETE CASCADE;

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

CREATE TABLE IF NOT EXISTS reminder_log (
  event_id INT UNSIGNED NOT NULL,
  occ_date DATE NOT NULL,
  sent_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id, occ_date),
  CONSTRAINT fk_rem_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pour vous donner les droits d'administration (remplacez l'email) :
-- UPDATE users SET is_admin = 1 WHERE email = 'votre@email.com';
