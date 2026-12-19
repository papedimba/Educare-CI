-- Phase 3b : modèles d'évaluation configurables (grilles/échelles). Un modèle ne contient AUCUNE donnée d'enfant.
-- Modifier un modèle crée une nouvelle version ; les évaluations déjà rédigées conservent un instantané de leur grille.
CREATE TABLE assessment_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  name VARCHAR(120) NOT NULL,
  specialty VARCHAR(20) NULL,
  version INT UNSIGNED NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'ACTIF',
  items_json MEDIUMTEXT NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  supersedes_id BIGINT UNSIGNED NULL,
  active_key TINYINT NULL DEFAULT 1,
  UNIQUE KEY uq_at_uuid (uuid),
  UNIQUE KEY uq_at_version (name, version),
  UNIQUE KEY uq_at_active (name, active_key),
  CONSTRAINT ck_at_status CHECK (status IN ('ACTIF','RETIRE')),
  CONSTRAINT fk_at_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_at_supersedes FOREIGN KEY (supersedes_id) REFERENCES assessment_templates(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE clinical_records
  ADD COLUMN template_id BIGINT UNSIGNED NULL AFTER session_id,
  ADD CONSTRAINT fk_cr_template FOREIGN KEY (template_id) REFERENCES assessment_templates(id);
