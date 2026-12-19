-- Phase 3 : équipe de prise en charge, dossier clinique chiffré, accès exceptionnel.
-- Les contenus cliniques ne sont JAMAIS stockés en clair (colonnes *_enc, chiffrement applicatif, usage « clinical »).

CREATE TABLE child_care_team (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role_in_care VARCHAR(40) NOT NULL,
  valid_from DATETIME NOT NULL,
  valid_to DATETIME NULL,
  active_key TINYINT NULL DEFAULT 1,
  end_reason VARCHAR(255) NULL,
  added_by BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_cct_uuid (uuid),
  UNIQUE KEY uq_cct_active (child_id, user_id, active_key),
  KEY ix_cct_user (user_id, active_key),
  CONSTRAINT fk_cct_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_cct_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_cct_added FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clinical_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(12) NOT NULL,
  occurred_at DATETIME NOT NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  visibility VARCHAR(8) NOT NULL DEFAULT 'TEAM',
  status VARCHAR(10) NOT NULL DEFAULT 'BROUILLON',
  content_enc MEDIUMTEXT NOT NULL,
  session_id BIGINT UNSIGNED NULL,
  validated_at DATETIME NULL,
  shared_by BIGINT UNSIGNED NULL,
  shared_at DATETIME NULL,
  deleted_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_cr_uuid (uuid),
  KEY ix_cr_child (child_id, deleted_at, occurred_at),
  KEY ix_cr_author (author_id),
  CONSTRAINT ck_cr_kind CHECK (kind IN ('OBSERVATION','ABC','EVALUATION','BILAN','SEANCE','MEDICAL')),
  CONSTRAINT ck_cr_vis CHECK (visibility IN ('PRIVATE','TEAM','PARENT')),
  CONSTRAINT ck_cr_status CHECK (status IN ('BROUILLON','VALIDE')),
  -- une donnée médicale ne peut jamais être partagée au portail parent
  CONSTRAINT ck_cr_medical CHECK (NOT (kind = 'MEDICAL' AND visibility = 'PARENT')),
  CONSTRAINT fk_cr_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_cr_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE clinical_record_addenda (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  content_enc MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_cra_uuid (uuid),
  KEY ix_cra_record (record_id),
  CONSTRAINT fk_cra_record FOREIGN KEY (record_id) REFERENCES clinical_records(id),
  CONSTRAINT fk_cra_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tout changement de visibilité est tracé (partage explicite = acte journalisé).
CREATE TABLE clinical_visibility_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT UNSIGNED NOT NULL,
  from_visibility VARCHAR(8) NULL,
  to_visibility VARCHAR(8) NOT NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NULL,
  changed_at DATETIME NOT NULL,
  KEY ix_cvl_record (record_id),
  CONSTRAINT fk_cvl_record FOREIGN KEY (record_id) REFERENCES clinical_records(id),
  CONSTRAINT fk_cvl_user FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Accès exceptionnel (« bris de glace ») : borné dans le temps, motivé, relu par la direction.
CREATE TABLE break_glass_grants (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL,
  granted_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  UNIQUE KEY uq_bg_uuid (uuid),
  KEY ix_bg_user (user_id, child_id, expires_at),
  CONSTRAINT fk_bg_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_bg_child FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le dossier clinique exige la 2FA pour tout le personnel concerné (rôles système ; sans effet sur une base vierge,
-- le seeder applique alors la même valeur à la création).
UPDATE roles SET requires_mfa = 1 WHERE code IN
  ('responsable_pedagogique','enseignant','educateur_specialise','orthophoniste','psychomotricien','ergotherapeute','kinesitherapeute');
