-- Phase 9 ter : images téléversées par la direction (bandeaux de pages et illustrations dans le texte).
-- Le fichier (JPEG ré-encodé, métadonnées retirées) vit hors DocumentRoot ; la base garde son empreinte et la
-- confirmation de la personne qui l'a téléversée (droits sur l'image, aucun enfant identifiable sans autorisation).
CREATE TABLE site_media (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid CHAR(36) NOT NULL,
  title VARCHAR(120) NOT NULL,
  alt_text VARCHAR(150) NOT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  rights_confirmed_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  retired_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_site_media_uuid (uuid),
  KEY idx_site_media_sha (sha256),
  CONSTRAINT ck_site_media_dim CHECK (width BETWEEN 1 AND 4000 AND height BETWEEN 1 AND 4000),
  CONSTRAINT fk_site_media_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- la photo d'un bandeau est soit une clé de la bibliothèque fournie, soit « media:<uuid> »
ALTER TABLE site_pages MODIFY banner_photo VARCHAR(48) NULL;
