-- Migration v4 -> v5 : sécurité des comptes (à exécuter UNE SEULE FOIS)
-- Utilisation : mysql -u UTILISATEUR -p NOM_DE_LA_BASE < sql/migration_v5.sql
-- ou phpMyAdmin : sélectionner la base, onglet SQL, coller ce fichier.

-- Changer de mot de passe déconnecte les autres appareils
ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 0 AFTER ical_token_hash;
