-- Migration v5 -> v6 : limites et suivi (à exécuter UNE SEULE FOIS, ou via php cron/migrate.php)
-- Utilisation : mysql -u UTILISATEUR -p NOM_DE_LA_BASE < sql/migration_v6.sql

-- Limite de débit de l'API (requêtes par minute et par clé)
CREATE TABLE IF NOT EXISTS api_rate (
  token_id     INT UNSIGNED NOT NULL,
  window_start DATETIME NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (token_id, window_start),
  CONSTRAINT fk_rate_token FOREIGN KEY (token_id) REFERENCES api_tokens(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des échecs d'envoi (emails, notifications), affiché dans l'administration
CREATE TABLE IF NOT EXISTS app_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  level      VARCHAR(10) NOT NULL DEFAULT 'error',
  source     VARCHAR(30) NOT NULL,
  message    VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
