-- Phase 9 quinquies : image de couverture d'une actualité (clé de la bibliothèque fournie ou « media:<uuid> »).
ALTER TABLE site_content ADD COLUMN cover_photo VARCHAR(48) NULL AFTER summary;
