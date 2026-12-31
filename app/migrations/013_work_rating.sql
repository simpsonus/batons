-- Note de l'œuvre entière (v0.49), à part des notes des séances (épisodes, visionnages…) ; rate_asked = note finale
-- déjà proposée (« Plus tard » ou note donnée) : on ne la propose qu'une fois.
ALTER TABLE works ADD COLUMN rating INTEGER;
ALTER TABLE works ADD COLUMN rate_asked INTEGER NOT NULL DEFAULT 0;
-- Ménage : Gaming History n'est plus utilisé (recherche arcade = liste MAME locale).
DELETE FROM user_settings WHERE name = 'gh_key';
