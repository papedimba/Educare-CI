-- Phase 7e : interventions scolaires. Établissements partenaires, missions (intervention d'une équipe dans un établissement), rapports relus par un autre.
-- Aucune donnée de santé dans les champs libres courts ; le rapport est chiffré. Pas de partage aux parents (question Q30).

CREATE TABLE school_partners (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  kind VARCHAR(10) NOT NULL,
  city VARCHAR(80) NULL,
  contact_name VARCHAR(120) NULL,
  contact_phone VARCHAR(30) NULL,
  contact_email VARCHAR(160) NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'ACTIF',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sch_p_uuid (uuid),
  UNIQUE KEY uq_sch_p_name (antenne_id, name),
  CONSTRAINT ck_sch_p_kind CHECK (kind IN ('CRECHE','PRIMAIRE','SECONDAIRE','AUTRE')),
  CONSTRAINT ck_sch_p_status CHECK (status IN ('ACTIF','INACTIF')),
  CONSTRAINT fk_sch_p_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sch_p_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE school_missions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  partner_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  mission_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  objective VARCHAR(500) NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'PLANIFIEE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sch_m_uuid (uuid),
  KEY ix_sch_m_date (antenne_id, mission_date),
  CONSTRAINT ck_sch_m_status CHECK (status IN ('PLANIFIEE','REALISEE','ANNULEE')),
  CONSTRAINT ck_sch_m_time CHECK (end_time > start_time),
  CONSTRAINT fk_sch_m_partner FOREIGN KEY (partner_id) REFERENCES school_partners(id),
  CONSTRAINT fk_sch_m_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sch_m_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE school_mission_staff (
  mission_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (mission_id, user_id),
  CONSTRAINT fk_sch_s_mission FOREIGN KEY (mission_id) REFERENCES school_missions(id),
  CONSTRAINT fk_sch_s_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enfants concernés par la mission (facultatif).
CREATE TABLE school_mission_children (
  mission_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (mission_id, child_id),
  CONSTRAINT fk_sch_c_mission FOREIGN KEY (mission_id) REFERENCES school_missions(id),
  CONSTRAINT fk_sch_c_child FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un rapport par mission. Quatre yeux : le relecteur est une autre personne que l'auteur (service + contrainte SQL).
CREATE TABLE school_mission_reports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  mission_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  content_enc TEXT NOT NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'BROUILLON',
  submitted_at DATETIME NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  return_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sch_r_uuid (uuid),
  UNIQUE KEY uq_sch_r_mission (mission_id),
  CONSTRAINT ck_sch_r_status CHECK (status IN ('BROUILLON','SOUMIS','VALIDE')),
  CONSTRAINT ck_sch_r_four_eyes CHECK (status <> 'VALIDE' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND reviewed_by <> author_id)),
  CONSTRAINT fk_sch_r_mission FOREIGN KEY (mission_id) REFERENCES school_missions(id),
  CONSTRAINT fk_sch_r_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_sch_r_author FOREIGN KEY (author_id) REFERENCES users(id),
  CONSTRAINT fk_sch_r_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
