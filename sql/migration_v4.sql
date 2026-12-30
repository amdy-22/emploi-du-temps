-- Migration v3 -> v4 : notifications sur téléphone et ordinateur (à exécuter UNE SEULE FOIS)
-- Utilisation : mysql -u UTILISATEUR -p NOM_DE_LA_BASE < sql/migration_v4.sql
-- ou phpMyAdmin : sélectionner la base, onglet SQL, coller ce fichier.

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
