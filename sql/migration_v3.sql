-- Migration v2 -> v3 : lien d'abonnement iCal (à exécuter UNE SEULE FOIS)
-- Utilisation : mysql -u root -p emploi_du_temps < sql/migration_v3.sql

ALTER TABLE users
  ADD COLUMN ical_token_hash CHAR(64) NULL AFTER last_login_at,
  ADD UNIQUE KEY uq_users_ical (ical_token_hash);
