-- Catégories « Arcade » (v0.42) : plateforme d'une partie (borne, MiSTer…) et sens du meilleur score par jeu
-- (0 = le plus haut gagne, 1 = le plus bas, pour les jeux au temps). Le score est la valeur du bâton.
ALTER TABLE events ADD COLUMN platform TEXT;
ALTER TABLE works ADD COLUMN score_low INTEGER NOT NULL DEFAULT 0;
