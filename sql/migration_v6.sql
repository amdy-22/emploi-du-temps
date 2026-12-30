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
