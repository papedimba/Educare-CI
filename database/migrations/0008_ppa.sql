-- Projet personnalisé d'accompagnement (PPA), versionné : une version validée n'est plus modifiable, on en crée une nouvelle.
CREATE TABLE ppa (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'BROUILLON',
  start_date DATE NOT NULL,
  review_date DATE NOT NULL,
  summary_enc MEDIUMTEXT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  validated_by BIGINT UNSIGNED NULL,
  validated_at DATETIME NULL,
  supersedes_id BIGINT UNSIGNED NULL,
  active_key TINYINT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_ppa_uuid (uuid),
  UNIQUE KEY uq_ppa_version (child_id, version),
  UNIQUE KEY uq_ppa_active (child_id, active_key),
  CONSTRAINT ck_ppa_status CHECK (status IN ('BROUILLON','ACTIF','ARCHIVE')),
  CONSTRAINT fk_ppa_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_ppa_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_ppa_supersedes FOREIGN KEY (supersedes_id) REFERENCES ppa(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ppa_objectives (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  ppa_id BIGINT UNSIGNED NOT NULL,
  domain VARCHAR(30) NOT NULL,
  description_enc MEDIUMTEXT NOT NULL,
  target_date DATE NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'EN_COURS',
  -- texte rédigé EXPRÈS pour les parents ; jamais dérivé automatiquement de la description clinique
  parent_visible_text VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_ppao_uuid (uuid),
  KEY ix_ppao_ppa (ppa_id),
  CONSTRAINT ck_ppao_status CHECK (status IN ('EN_COURS','ATTEINT','ABANDONNE')),
  CONSTRAINT fk_ppao_ppa FOREIGN KEY (ppa_id) REFERENCES ppa(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
