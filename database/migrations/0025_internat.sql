-- Phase 7a : module Internat (admissions, suivi quotidien, présences de nuit). Contenus chiffrés (finalité « boarding »).

CREATE TABLE boarding_admissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  status VARCHAR(6) NOT NULL DEFAULT 'ACTIVE',
  active_key TINYINT NULL DEFAULT 1,
  notes_enc TEXT NULL,
  end_reason VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  ended_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_ba_uuid (uuid),
  UNIQUE KEY uq_ba_active (child_id, active_key),
  KEY ix_ba_antenne (antenne_id, status),
  CONSTRAINT ck_ba_status CHECK (status IN ('ACTIVE','ENDED')),
  CONSTRAINT ck_ba_state CHECK ((status = 'ACTIVE' AND end_date IS NULL AND active_key IS NOT NULL)
                             OR (status = 'ENDED' AND end_date IS NOT NULL AND end_date >= start_date AND active_key IS NULL AND end_reason IS NOT NULL)),
  CONSTRAINT fk_ba_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_ba_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ba_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_ba_ender FOREIGN KEY (ended_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi quotidien : entrées immuables (rectification = nouvelle entrée qui référence l'ancienne).
CREATE TABLE boarding_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  admission_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  entry_date DATE NOT NULL,
  kind VARCHAR(12) NOT NULL,
  content_enc TEXT NOT NULL,
  visibility VARCHAR(6) NOT NULL DEFAULT 'TEAM',
  shared_by BIGINT UNSIGNED NULL,
  shared_at DATETIME NULL,
  share_reason VARCHAR(255) NULL,
  corrects_id BIGINT UNSIGNED NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_be_uuid (uuid),
  KEY ix_be_adm (admission_id, entry_date, id),
  KEY ix_be_child_vis (child_id, visibility, entry_date),
  CONSTRAINT ck_be_kind CHECK (kind IN ('REPAS','SOMMEIL','ACTIVITE','TRANSMISSION','INCIDENT','SANTE')),
  CONSTRAINT ck_be_vis CHECK (visibility IN ('TEAM','PARENT')),
  -- Jamais de donnée de santé visible des parents ; tout partage est un acte tracé (qui, quand, pourquoi).
  CONSTRAINT ck_be_health CHECK (kind <> 'SANTE' OR visibility = 'TEAM'),
  CONSTRAINT ck_be_share CHECK (visibility = 'TEAM' OR (shared_by IS NOT NULL AND shared_at IS NOT NULL AND share_reason IS NOT NULL)),
  CONSTRAINT fk_be_adm FOREIGN KEY (admission_id) REFERENCES boarding_admissions(id),
  CONSTRAINT fk_be_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_be_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_be_sharer FOREIGN KEY (shared_by) REFERENCES users(id),
  CONSTRAINT fk_be_corrects FOREIGN KEY (corrects_id) REFERENCES boarding_entries(id),
  CONSTRAINT fk_be_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Présence de nuit (appel du soir) : une ligne par admission et par nuit.
CREATE TABLE boarding_nights (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admission_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  night_date DATE NOT NULL,
  status VARCHAR(10) NOT NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  UNIQUE KEY uq_bn (admission_id, night_date),
  KEY ix_bn_antenne (antenne_id, night_date),
  CONSTRAINT ck_bn_status CHECK (status IN ('PRESENT','ABSENT','PERMISSION')),
  CONSTRAINT fk_bn_adm FOREIGN KEY (admission_id) REFERENCES boarding_admissions(id),
  CONSTRAINT fk_bn_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_bn_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_bn_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Droit parent « voir l'internat » : par défaut, comme les suivis (autorité parentale). Rattrapage des liens actifs existants.
INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
SELECT cg.id, 'portal.boarding.view', 1, UTC_TIMESTAMP() FROM child_guardians cg
WHERE cg.valid_to IS NULL AND cg.has_parental_authority = 1
  AND NOT EXISTS (SELECT 1 FROM guardian_permissions gp WHERE gp.child_guardian_id = cg.id AND gp.permission_code = 'portal.boarding.view' AND gp.valid_to IS NULL);
