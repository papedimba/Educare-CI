-- Demande de préinscription d'un autre enfant depuis l'Espace Parents (type FRATRIE).
ALTER TABLE portal_requests DROP CONSTRAINT ck_prq_kind;
ALTER TABLE portal_requests ADD CONSTRAINT ck_prq_kind CHECK (kind IN ('RDV','ATTESTATION','COORDONNEES','ABSENCE','FRATRIE'));
