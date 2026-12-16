-- Schéma MySQL / MariaDB pour l'application "Mon Emploi du Temps"
-- Utilisation : mysql -u root -p < sql/schema.sql

CREATE DATABASE IF NOT EXISTS emploi_du_temps
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE emploi_du_temps;

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  week_start_hour TINYINT UNSIGNED NOT NULL DEFAULT 7,
  week_end_hour   TINYINT UNSIGNED NOT NULL DEFAULT 21,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id  INT UNSIGNED NOT NULL,
  name     VARCHAR(60) NOT NULL,
  color    CHAR(7) NOT NULL DEFAULT '#4f46e5',
  UNIQUE KEY uq_cat_user_name (user_id, name),
  CONSTRAINT fk_cat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un événement est soit ponctuel (recurrence = 'none'), soit hebdomadaire
-- (recurrence = 'weekly') : il se répète alors sur les jours listés dans
-- "weekdays" (1 = lundi ... 7 = dimanche) à partir de start_date et
-- jusqu'à repeat_until (NULL = sans fin).
CREATE TABLE IF NOT EXISTS events (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  category_id  INT UNSIGNED NULL,
  title        VARCHAR(150) NOT NULL,
  location     VARCHAR(150) NULL,
  notes        TEXT NULL,
  start_date   DATE NOT NULL,
  start_time   TIME NOT NULL,
  end_time     TIME NOT NULL,
  recurrence   ENUM('none','weekly') NOT NULL DEFAULT 'none',
  weekdays     VARCHAR(13) NULL,
  repeat_until DATE NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_events_user_date (user_id, start_date),
  CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ev_cat  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Occurrences supprimées d'un événement récurrent (ex. cours annulé un jour précis)
CREATE TABLE IF NOT EXISTS event_exceptions (
  event_id       INT UNSIGNED NOT NULL,
  exception_date DATE NOT NULL,
  PRIMARY KEY (event_id, exception_date),
  CONSTRAINT fk_exc_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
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
