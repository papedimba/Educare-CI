-- Phase 9 bis : la règle des quatre yeux du site public devient un réglage (`site.four_eyes`).
-- Décision de la direction : une seule personne gère le site pour le moment ; la règle sera réactivée plus tard.
-- Quand le réglage est désactivé, l'auteur peut publier son propre texte ; la ligne le consigne (`self_published = 1`)
-- et l'audit l'enregistre. Quand il est actif, le service refuse et la contrainte SQL reste en vigueur pour
-- tout contenu publié sans ce marquage.
ALTER TABLE site_content ADD COLUMN self_published TINYINT(1) NOT NULL DEFAULT 0 AFTER published_at;

ALTER TABLE site_content DROP CONSTRAINT ck_pub_c_publish;

ALTER TABLE site_content ADD CONSTRAINT ck_pub_c_publish CHECK (
     (status = 'BROUILLON' AND published_by IS NULL AND published_at IS NULL AND live_key IS NULL AND self_published = 0)
  OR (status = 'PUBLIE' AND published_by IS NOT NULL AND (published_by <> created_by OR self_published = 1) AND published_at IS NOT NULL AND live_key = slug)
  OR (status = 'ARCHIVE' AND published_by IS NOT NULL AND (published_by <> created_by OR self_published = 1) AND published_at IS NOT NULL AND live_key IS NULL));

INSERT INTO settings (antenne_id, setting_key, setting_value, updated_at)
SELECT NULL, 'site.four_eyes', '0', UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE antenne_id IS NULL AND setting_key = 'site.four_eyes');
