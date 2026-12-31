-- Migration v6 -> v7 : protection contre la force brute répartie (php cron/migrate.php)

-- IP d'où chaque compte s'est déjà connecté (empreintes), autorisées même pendant une attaque
CREATE TABLE IF NOT EXISTS login_known_ips (
  user_id INT UNSIGNED NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  last_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, ip_hash),
  CONSTRAINT fk_known_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
