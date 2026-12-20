-- Phase 7f : coaching parental. Accompagnement des familles (dossier par enfant, notes chiffrées, partage motivé aux parents)
-- et formations parentales (sessions, inscriptions des responsables, présences). Les rendez-vous utilisent le module existant (Phase 3b).

CREATE TABLE coaching_cases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  coach_id BIGINT UNSIGNED NOT NULL,
  goal_enc TEXT NOT NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'OUVERT',
  active_key TINYINT NULL DEFAULT 1,
  opened_on DATE NOT NULL,
  closed_on DATE NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_cch_c_uuid (uuid),
  UNIQUE KEY uq_cch_c_active (child_id, active_key),
  KEY ix_cch_c_coach (coach_id, status),
  CONSTRAINT ck_cch_c_status CHECK ((status = 'OUVERT' AND closed_on IS NULL AND active_key IS NOT NULL) OR (status = 'CLOS' AND closed_on IS NOT NULL AND active_key IS NULL)),
  CONSTRAINT fk_cch_c_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_cch_c_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_cch_c_coach FOREIGN KEY (coach_id) REFERENCES users(id),
  CONSTRAINT fk_cch_c_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notes de suivi : texte chiffré ; visibles des parents seulement après un partage motivé.
CREATE TABLE coaching_notes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  case_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  note_date DATE NOT NULL,
  kind VARCHAR(10) NOT NULL,
  content_enc TEXT NOT NULL,
  parent_visible TINYINT(1) NOT NULL DEFAULT 0,
  share_reason VARCHAR(255) NULL,
  shared_by BIGINT UNSIGNED NULL,
  shared_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_cch_n_uuid (uuid),
  KEY ix_cch_n_case (case_id, note_date),
  CONSTRAINT ck_cch_n_kind CHECK (kind IN ('ENTRETIEN','APPEL','VISITE','AUTRE')),
  CONSTRAINT ck_cch_n_share CHECK (parent_visible = 0 OR (share_reason IS NOT NULL AND shared_by IS NOT NULL AND shared_at IS NOT NULL)),
  CONSTRAINT fk_cch_n_case FOREIGN KEY (case_id) REFERENCES coaching_cases(id),
  CONSTRAINT fk_cch_n_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_cch_n_user FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_cch_n_sharer FOREIGN KEY (shared_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coaching_workshops (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  theme VARCHAR(100) NULL,
  workshop_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  location VARCHAR(150) NULL,
  capacity SMALLINT UNSIGNED NOT NULL,
  trainer_id BIGINT UNSIGNED NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'PLANIFIE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_cch_w_uuid (uuid),
  KEY ix_cch_w_date (antenne_id, workshop_date),
  CONSTRAINT ck_cch_w_status CHECK (status IN ('PLANIFIE','ANNULE')),
  CONSTRAINT ck_cch_w_time CHECK (end_time > start_time),
  CONSTRAINT ck_cch_w_cap CHECK (capacity BETWEEN 1 AND 300),
  CONSTRAINT fk_cch_w_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_cch_w_trainer FOREIGN KEY (trainer_id) REFERENCES users(id),
  CONSTRAINT fk_cch_w_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inscription d'un responsable légal (pas d'un enfant) à une formation parentale. Pas de motif libre d'absence.
CREATE TABLE coaching_registrations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  workshop_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'INSCRIT',
  active_key TINYINT NULL DEFAULT 1,
  attendance VARCHAR(7) NULL,
  registered_via VARCHAR(6) NOT NULL DEFAULT 'STAFF',
  registered_by BIGINT UNSIGNED NOT NULL,
  recorded_by BIGINT UNSIGNED NULL,
  recorded_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_cch_r_uuid (uuid),
  UNIQUE KEY uq_cch_r_active (workshop_id, guardian_id, active_key),
  KEY ix_cch_r_guardian (guardian_id, status),
  CONSTRAINT ck_cch_r_status CHECK ((status = 'INSCRIT' AND active_key IS NOT NULL) OR (status = 'ANNULE' AND active_key IS NULL AND attendance IS NULL)),
  CONSTRAINT ck_cch_r_att CHECK (attendance IS NULL OR attendance IN ('PRESENT','ABSENT')),
  CONSTRAINT ck_cch_r_att_ev CHECK (attendance IS NULL OR (recorded_by IS NOT NULL AND recorded_at IS NOT NULL)),
  CONSTRAINT ck_cch_r_via CHECK (registered_via IN ('STAFF','PORTAL')),
  CONSTRAINT fk_cch_r_workshop FOREIGN KEY (workshop_id) REFERENCES coaching_workshops(id),
  CONSTRAINT fk_cch_r_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  CONSTRAINT fk_cch_r_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_cch_r_user FOREIGN KEY (registered_by) REFERENCES users(id),
  CONSTRAINT fk_cch_r_rec FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Droits parent : voir le suivi partagé ; s'inscrire aux formations parentales (autorité parentale par défaut, rattrapage des liens actifs).
INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
SELECT cg.id, p.code, 1, UTC_TIMESTAMP() FROM child_guardians cg JOIN (SELECT 'portal.coaching.view' AS code UNION ALL SELECT 'portal.coaching.register') p
WHERE cg.valid_to IS NULL AND cg.has_parental_authority = 1
  AND NOT EXISTS (SELECT 1 FROM guardian_permissions gp WHERE gp.child_guardian_id = cg.id AND gp.permission_code = p.code AND gp.valid_to IS NULL);
