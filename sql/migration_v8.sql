-- Migration v7 -> v8 : fiche des comptes dans l'administration (php cron/migrate.php)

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
