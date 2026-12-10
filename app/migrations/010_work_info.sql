-- État d'une série d'après son catalogue (v0.41) : JSON {status: running|ended|canceled|null,
-- next: {season, episode, date}|null, announced: n° de saison annoncée non diffusée|null}.
ALTER TABLE works ADD COLUMN info TEXT;
