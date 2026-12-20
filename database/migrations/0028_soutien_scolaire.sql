-- Phase 7c : soutien scolaire. Ateliers distincts des classes (un enfant reste inscrit dans sa classe et peut suivre un ou plusieurs ateliers).

CREATE TABLE support_groups (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  school_year_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  subject VARCHAR(80) NOT NULL,
  capacity SMALLINT UNSIGNED NOT NULL,
  status VARCHAR(6) NOT NULL DEFAULT 'ACTIF',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sg2_uuid (uuid),
  UNIQUE KEY uq_sg2_name (antenne_id, school_year_id, name),
  CONSTRAINT ck_sps_status CHECK (status IN ('ACTIF','CLOS')),
  CONSTRAINT ck_sps_cap CHECK (capacity BETWEEN 1 AND 60),
  CONSTRAINT fk_sps_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sps_year FOREIGN KEY (school_year_id) REFERENCES school_years(id),
  CONSTRAINT fk_sps_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_group_staff (
  group_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (group_id, user_id),
  CONSTRAINT fk_sps_gs_group FOREIGN KEY (group_id) REFERENCES support_groups(id),
  CONSTRAINT fk_sps_gs_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_members (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  group_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(6) NOT NULL DEFAULT 'ACTIF',
  active_key TINYINT NULL DEFAULT 1,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  added_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sps_m_uuid (uuid),
  UNIQUE KEY uq_sps_m_active (group_id, child_id, active_key),
  KEY ix_sps_m_child (child_id, status),
  CONSTRAINT ck_sps_m_status CHECK ((status = 'ACTIF' AND end_date IS NULL AND active_key IS NOT NULL) OR (status = 'SORTI' AND end_date IS NOT NULL AND active_key IS NULL)),
  CONSTRAINT fk_sps_m_group FOREIGN KEY (group_id) REFERENCES support_groups(id),
  CONSTRAINT fk_sps_m_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_sps_m_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sps_m_user FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  group_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  topic VARCHAR(150) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'PLANIFIEE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sps_s_uuid (uuid),
  KEY ix_sps_s_group (group_id, session_date),
  CONSTRAINT ck_sps_s_status CHECK (status IN ('PLANIFIEE','ANNULEE')),
  CONSTRAINT ck_sps_s_time CHECK (end_time > start_time),
  CONSTRAINT fk_sps_s_group FOREIGN KEY (group_id) REFERENCES support_groups(id),
  CONSTRAINT fk_sps_s_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sps_s_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pas de motif libre d'absence : il pourrait révéler une donnée de santé.
CREATE TABLE support_attendance (
  session_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(7) NOT NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  PRIMARY KEY (session_id, child_id),
  CONSTRAINT ck_sps_a_status CHECK (status IN ('PRESENT','ABSENT','EXCUSE','RETARD')),
  CONSTRAINT fk_sps_a_session FOREIGN KEY (session_id) REFERENCES support_sessions(id),
  CONSTRAINT fk_sps_a_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_sps_a_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Objectifs individuels : texte chiffré ; visibles des parents seulement après un partage motivé.
CREATE TABLE support_objectives (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  group_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  text_enc TEXT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'A_TRAVAILLER',
  parent_visible TINYINT(1) NOT NULL DEFAULT 0,
  share_reason VARCHAR(255) NULL,
  shared_by BIGINT UNSIGNED NULL,
  shared_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sps_o_uuid (uuid),
  KEY ix_sps_o_child (child_id, group_id),
  CONSTRAINT ck_sps_o_status CHECK (status IN ('A_TRAVAILLER','EN_COURS','ACQUIS')),
  CONSTRAINT ck_sps_o_share CHECK (parent_visible = 0 OR (share_reason IS NOT NULL AND shared_by IS NOT NULL AND shared_at IS NOT NULL)),
  CONSTRAINT fk_sps_o_group FOREIGN KEY (group_id) REFERENCES support_groups(id),
  CONSTRAINT fk_sps_o_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_sps_o_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sps_o_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_sps_o_sharer FOREIGN KEY (shared_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Droit parent « voir le soutien scolaire » : par défaut avec l'autorité parentale ; rattrapage des liens actifs.
INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
SELECT cg.id, 'portal.support.view', 1, UTC_TIMESTAMP() FROM child_guardians cg
WHERE cg.valid_to IS NULL AND cg.has_parental_authority = 1
  AND NOT EXISTS (SELECT 1 FROM guardian_permissions gp WHERE gp.child_guardian_id = cg.id AND gp.permission_code = 'portal.support.view' AND gp.valid_to IS NULL);
