-- Phase 5b : circuit de relecture des comptes rendus, réponses des parents, confirmation de lecture, préférences de notification.

ALTER TABLE clinical_records
  DROP CONSTRAINT ck_cr_status,
  ADD COLUMN submitted_at DATETIME NULL AFTER validated_at,
  ADD COLUMN validated_by BIGINT UNSIGNED NULL AFTER submitted_at,
  ADD CONSTRAINT ck_cr_status CHECK (status IN ('BROUILLON','SOUMIS','VALIDE')),
  ADD CONSTRAINT ck_cr_reviewer CHECK (validated_by IS NULL OR validated_by <> author_id),
  ADD CONSTRAINT fk_cr_validator FOREIGN KEY (validated_by) REFERENCES users(id);

CREATE TABLE clinical_review_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(8) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_crl_record (record_id, id),
  CONSTRAINT ck_crl_action CHECK (action IN ('SUBMIT','VALIDATE','RETURN')),
  CONSTRAINT fk_crl_record FOREIGN KEY (record_id) REFERENCES clinical_records(id),
  CONSTRAINT fk_crl_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Échanges du parent sur un écrit partagé (corps chiffrés, finalité « message »).
CREATE TABLE record_replies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  body_enc TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  seen_at DATETIME NULL,
  UNIQUE KEY uq_rr_uuid (uuid),
  KEY ix_rr_record (record_id, id),
  CONSTRAINT ck_rr_kind CHECK (kind IN ('REPONSE','DOMICILE','SIGNALEMENT')),
  CONSTRAINT fk_rr_record FOREIGN KEY (record_id) REFERENCES clinical_records(id),
  CONSTRAINT fk_rr_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  CONSTRAINT fk_rr_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE record_reads (
  record_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  read_at DATETIME NOT NULL,
  PRIMARY KEY (record_id, guardian_id),
  CONSTRAINT fk_rd_record FOREIGN KEY (record_id) REFERENCES clinical_records(id),
  CONSTRAINT fk_rd_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notification_preferences (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  email_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL,
  CONSTRAINT fk_np_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nouveau droit parent « répondre aux suivis » : accordé aux liens actifs ayant l'autorité parentale (comme « demander un rendez-vous »).
INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
  SELECT id, 'portal.followups.reply', 1, UTC_TIMESTAMP() FROM child_guardians WHERE valid_to IS NULL AND has_parental_authority = 1;
