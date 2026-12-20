-- Phase 7b : formation AESH (adultes en formation : aucune donnée d'enfant dans ce module).

ALTER TABLE service_catalog
  DROP CONSTRAINT ck_sc_cat,
  ADD CONSTRAINT ck_sc_cat CHECK (category IN ('INSCRIPTION','SCOLARITE','MENSUALITE','THERAPIE','RESTAURATION','TRANSPORT','ACTIVITE','INTERNAT','FORMATION'));

-- Vagues (promotions)
CREATE TABLE aesh_cohorts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  capacity SMALLINT UNSIGNED NOT NULL,
  fee BIGINT UNSIGNED NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'PLANIFIEE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_ac_uuid (uuid),
  UNIQUE KEY uq_ac_name (antenne_id, name),
  CONSTRAINT ck_ah_ac_status CHECK (status IN ('PLANIFIEE','EN_COURS','TERMINEE','ANNULEE')),
  CONSTRAINT ck_ah_ac_dates CHECK (end_date > start_date),
  CONSTRAINT ck_ah_ac_cap CHECK (capacity BETWEEN 1 AND 500),
  CONSTRAINT fk_ah_ac_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_ac_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Candidats (personnes adultes) ; notes de sélection chiffrées
CREATE TABLE aesh_candidates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  birth_date DATE NULL,
  phone VARCHAR(30) NOT NULL,
  email VARCHAR(190) NULL,
  notes_enc TEXT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_acd_uuid (uuid),
  KEY ix_acd_name (antenne_id, last_name, first_name),
  CONSTRAINT fk_ah_acd_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_acd_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Candidature d'une personne à une vague ; apprenant = statut ADMIS. Résultat final : proposé par l'un, validé par un AUTRE.
CREATE TABLE aesh_enrollments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  candidate_id BIGINT UNSIGNED NOT NULL,
  cohort_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'CANDIDAT',
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_reason VARCHAR(255) NULL,
  payer_id BIGINT UNSIGNED NULL,
  invoice_id BIGINT UNSIGNED NULL,
  result VARCHAR(8) NULL,
  result_average INT UNSIGNED NULL,
  result_proposed_by BIGINT UNSIGNED NULL,
  result_proposed_at DATETIME NULL,
  result_validated_by BIGINT UNSIGNED NULL,
  result_validated_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_ae_uuid (uuid),
  UNIQUE KEY uq_ae_pair (candidate_id, cohort_id),
  KEY ix_ae_cohort (cohort_id, status),
  CONSTRAINT ck_ah_ae_status CHECK (status IN ('CANDIDAT','ADMIS','REFUSE','ABANDON')),
  CONSTRAINT ck_ah_ae_result CHECK (result IS NULL OR result IN ('REUSSI','AJOURNE')),
  CONSTRAINT ck_ah_ae_reason CHECK (status NOT IN ('REFUSE','ABANDON') OR decision_reason IS NOT NULL),
  CONSTRAINT ck_ah_ae_four_eyes CHECK (result_validated_by IS NULL OR (result_proposed_by IS NOT NULL AND result_validated_by <> result_proposed_by)),
  CONSTRAINT ck_ah_ae_result_admis CHECK (result IS NULL OR status = 'ADMIS'),
  CONSTRAINT fk_ah_ae_cand FOREIGN KEY (candidate_id) REFERENCES aesh_candidates(id),
  CONSTRAINT fk_ah_ae_cohort FOREIGN KEY (cohort_id) REFERENCES aesh_cohorts(id),
  CONSTRAINT fk_ah_ae_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_ae_payer FOREIGN KEY (payer_id) REFERENCES payers(id),
  CONSTRAINT fk_ah_ae_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aesh_courses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  cohort_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  hours SMALLINT UNSIGNED NOT NULL,
  trainer_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_acr_uuid (uuid),
  UNIQUE KEY uq_acr_title (cohort_id, title),
  CONSTRAINT ck_ah_acr_hours CHECK (hours BETWEEN 1 AND 500),
  CONSTRAINT fk_ah_acr_cohort FOREIGN KEY (cohort_id) REFERENCES aesh_cohorts(id),
  CONSTRAINT fk_ah_acr_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_acr_trainer FOREIGN KEY (trainer_id) REFERENCES users(id),
  CONSTRAINT fk_ah_acr_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aesh_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  cohort_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  course_id BIGINT UNSIGNED NULL,
  session_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  room VARCHAR(80) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'PLANIFIEE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_as_uuid (uuid),
  KEY ix_as_cohort (cohort_id, session_date),
  CONSTRAINT ck_ah_as_status CHECK (status IN ('PLANIFIEE','ANNULEE')),
  CONSTRAINT ck_ah_as_time CHECK (end_time > start_time),
  CONSTRAINT fk_ah_as_cohort FOREIGN KEY (cohort_id) REFERENCES aesh_cohorts(id),
  CONSTRAINT fk_ah_as_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_as_course FOREIGN KEY (course_id) REFERENCES aesh_courses(id),
  CONSTRAINT fk_ah_as_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aesh_attendance (
  session_id BIGINT UNSIGNED NOT NULL,
  enrollment_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(7) NOT NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  PRIMARY KEY (session_id, enrollment_id),
  CONSTRAINT ck_ah_aa_status CHECK (status IN ('PRESENT','ABSENT','EXCUSE')),
  CONSTRAINT fk_ah_aa_session FOREIGN KEY (session_id) REFERENCES aesh_sessions(id),
  CONSTRAINT fk_ah_aa_enr FOREIGN KEY (enrollment_id) REFERENCES aesh_enrollments(id),
  CONSTRAINT fk_ah_aa_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Évaluations : barème en points entiers, notes en centièmes de points, coefficient entier
CREATE TABLE aesh_assessments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  cohort_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  course_id BIGINT UNSIGNED NULL,
  title VARCHAR(150) NOT NULL,
  kind VARCHAR(8) NOT NULL,
  assess_date DATE NOT NULL,
  max_score SMALLINT UNSIGNED NOT NULL,
  weight TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_aas_uuid (uuid),
  KEY ix_aas_cohort (cohort_id),
  CONSTRAINT ck_ah_aas_kind CHECK (kind IN ('CONTROLE','EXAMEN','PRATIQUE')),
  CONSTRAINT ck_ah_aas_max CHECK (max_score BETWEEN 1 AND 100),
  CONSTRAINT ck_ah_aas_weight CHECK (weight BETWEEN 1 AND 10),
  CONSTRAINT fk_ah_aas_cohort FOREIGN KEY (cohort_id) REFERENCES aesh_cohorts(id),
  CONSTRAINT fk_ah_aas_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_aas_course FOREIGN KEY (course_id) REFERENCES aesh_courses(id),
  CONSTRAINT fk_ah_aas_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aesh_grades (
  assessment_id BIGINT UNSIGNED NOT NULL,
  enrollment_id BIGINT UNSIGNED NOT NULL,
  score INT UNSIGNED NOT NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  PRIMARY KEY (assessment_id, enrollment_id),
  CONSTRAINT fk_ah_ag_ass FOREIGN KEY (assessment_id) REFERENCES aesh_assessments(id),
  CONSTRAINT fk_ah_ag_enr FOREIGN KEY (enrollment_id) REFERENCES aesh_enrollments(id),
  CONSTRAINT fk_ah_ag_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stage, rapport de stage et soutenance (notes sur 20, en centièmes)
CREATE TABLE aesh_internships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  enrollment_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  structure_name VARCHAR(160) NOT NULL,
  tutor_name VARCHAR(120) NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'PLANIFIE',
  evaluation_score INT UNSIGNED NULL,
  report_submitted_on DATE NULL,
  defense_date DATE NULL,
  defense_score INT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_ai_uuid (uuid),
  KEY ix_ai_enr (enrollment_id),
  CONSTRAINT ck_ah_ai_status CHECK (status IN ('PLANIFIE','TERMINE','ANNULE')),
  CONSTRAINT ck_ah_ai_dates CHECK (end_date >= start_date),
  CONSTRAINT ck_ah_ai_scores CHECK ((evaluation_score IS NULL OR evaluation_score <= 2000) AND (defense_score IS NULL OR defense_score <= 2000)),
  CONSTRAINT fk_ah_ai_enr FOREIGN KEY (enrollment_id) REFERENCES aesh_enrollments(id),
  CONSTRAINT fk_ah_ai_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_ai_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Attestations : une par apprenant, numérotées ; jamais supprimées (révocation motivée)
CREATE TABLE aesh_certificates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  enrollment_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  number VARCHAR(30) NOT NULL,
  issued_by BIGINT UNSIGNED NOT NULL,
  issued_at DATETIME NOT NULL,
  revoked_by BIGINT UNSIGNED NULL,
  revoked_at DATETIME NULL,
  revoke_reason VARCHAR(255) NULL,
  UNIQUE KEY uq_acf_uuid (uuid),
  UNIQUE KEY uq_acf_enr (enrollment_id),
  UNIQUE KEY uq_acf_no (number),
  CONSTRAINT ck_ah_acf_rev CHECK ((revoked_at IS NULL AND revoke_reason IS NULL AND revoked_by IS NULL) OR (revoked_at IS NOT NULL AND revoke_reason IS NOT NULL AND revoked_by IS NOT NULL)),
  CONSTRAINT fk_ah_acf_enr FOREIGN KEY (enrollment_id) REFERENCES aesh_enrollments(id),
  CONSTRAINT fk_ah_acf_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_acf_issuer FOREIGN KEY (issued_by) REFERENCES users(id),
  CONSTRAINT fk_ah_acf_revoker FOREIGN KEY (revoked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supports pédagogiques : liens https (aucun fichier hébergé dans cette phase)
CREATE TABLE aesh_materials (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  cohort_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  url VARCHAR(500) NOT NULL,
  added_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_am_uuid (uuid),
  KEY ix_am_cohort (cohort_id),
  CONSTRAINT ck_ah_am_url CHECK (url LIKE 'https://%'),
  CONSTRAINT fk_ah_am_cohort FOREIGN KEY (cohort_id) REFERENCES aesh_cohorts(id),
  CONSTRAINT fk_ah_am_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ah_am_user FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
