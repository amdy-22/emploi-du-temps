-- Migration v4 -> v5 : sécurité des comptes (à exécuter UNE SEULE FOIS)
-- Utilisation : mysql -u UTILISATEUR -p NOM_DE_LA_BASE < sql/migration_v5.sql
-- ou phpMyAdmin : sélectionner la base, onglet SQL, coller ce fichier.

-- Changer de mot de passe déconnecte les autres appareils
ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 0 AFTER ical_token_hash;

-- Limite d'envoi des emails (mot de passe oublié, confirmation), par adresse et par IP
CREATE TABLE IF NOT EXISTS email_throttle (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind    VARCHAR(20) NOT NULL,
  email   VARCHAR(190) NOT NULL,
  ip      VARCHAR(45) NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_throttle_email (kind, email, sent_at),
  KEY idx_throttle_ip (ip, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi des tâches planifiées (dernier passage du cron des rappels)
CREATE TABLE IF NOT EXISTS app_state (
  name       VARCHAR(50) PRIMARY KEY,
  value      VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
