-- Carnet d'une œuvre (v0.44) : texte Markdown libre (chapitres, cases à cocher), date de dernière modification (UTC).
ALTER TABLE works ADD COLUMN notes TEXT;
ALTER TABLE works ADD COLUMN notes_at TEXT;
