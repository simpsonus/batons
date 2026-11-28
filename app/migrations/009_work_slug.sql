-- Identifiant texte de l'œuvre sur le site du catalogue, quand l'adresse publique ne passe pas par l'id (RAWG, v0.35).
ALTER TABLE works ADD COLUMN slug TEXT;
