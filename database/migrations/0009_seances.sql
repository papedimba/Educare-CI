-- Séances thérapeutiques / éducatives et planning. Non-chevauchement vérifié transactionnellement (verrous ordonnés).
CREATE TABLE therapy_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  room_id BIGINT UNSIGNED NULL,
  therapist_id BIGINT UNSIGNED NOT NULL,
  specialty VARCHAR(20) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'INDIVIDUELLE',
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'PLANIFIEE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_ts_uuid (uuid),
  KEY ix_ts_therapist (therapist_id, starts_at, ends_at),
  KEY ix_ts_room (room_id, starts_at, ends_at),
  KEY ix_ts_antenne (antenne_id, starts_at),
  CONSTRAINT ck_ts_kind CHECK (kind IN ('INDIVIDUELLE','COLLECTIVE')),
  CONSTRAINT ck_ts_status CHECK (status IN ('PLANIFIEE','REALISEE','ANNULEE')),
  CONSTRAINT ck_ts_time CHECK (ends_at > starts_at),
  CONSTRAINT fk_ts_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ts_room FOREIGN KEY (room_id) REFERENCES rooms(id),
  CONSTRAINT fk_ts_therapist FOREIGN KEY (therapist_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE session_participants (
  session_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  attendance VARCHAR(8) NULL,
  PRIMARY KEY (session_id, child_id),
  KEY ix_sp_child (child_id),
  CONSTRAINT ck_sp_att CHECK (attendance IS NULL OR attendance IN ('PRESENT','ABSENT','EXCUSE')),
  CONSTRAINT fk_sp_session FOREIGN KEY (session_id) REFERENCES therapy_sessions(id),
  CONSTRAINT fk_sp_child FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE clinical_records ADD CONSTRAINT fk_cr_session FOREIGN KEY (session_id) REFERENCES therapy_sessions(id);
