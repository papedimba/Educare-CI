-- Rendez-vous, congés/absences du personnel, remplacements de séances.
CREATE TABLE appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  room_id BIGINT UNSIGNED NULL,
  kind VARCHAR(16) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'CONFIRME',
  child_id BIGINT UNSIGNED NULL,
  organizer_id BIGINT UNSIGNED NOT NULL,
  requested_by_guardian_id BIGINT UNSIGNED NULL,
  note_enc TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_ap_uuid (uuid),
  KEY ix_ap_antenne (antenne_id, starts_at),
  KEY ix_ap_room (room_id, starts_at, ends_at),
  KEY ix_ap_child (child_id, starts_at),
  CONSTRAINT ck_ap_kind CHECK (kind IN ('REUNION_PARENTS','BILAN','SYNTHESE_EQUIPE','ADMINISTRATIF')),
  CONSTRAINT ck_ap_status CHECK (status IN ('DEMANDE','CONFIRME','ANNULE','REALISE')),
  CONSTRAINT ck_ap_time CHECK (ends_at > starts_at),
  CONSTRAINT fk_ap_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_ap_room FOREIGN KEY (room_id) REFERENCES rooms(id),
  CONSTRAINT fk_ap_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_ap_org FOREIGN KEY (organizer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_participants (
  appointment_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (appointment_id, user_id),
  KEY ix_apu_user (user_id),
  CONSTRAINT fk_apu_ap FOREIGN KEY (appointment_id) REFERENCES appointments(id),
  CONSTRAINT fk_apu_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pas de motif médical libre : le type suffit (un motif de santé du personnel est une donnée sensible).
CREATE TABLE staff_leaves (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  from_date DATE NOT NULL,
  to_date DATE NOT NULL,
  kind VARCHAR(10) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'DEMANDE',
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sl_uuid (uuid),
  KEY ix_sl_user (user_id, status, from_date, to_date),
  CONSTRAINT ck_sl_kind CHECK (kind IN ('CONGE','FORMATION','ABSENCE')),
  CONSTRAINT ck_sl_status CHECK (status IN ('DEMANDE','APPROUVE','REFUSE','ANNULE')),
  CONSTRAINT ck_sl_dates CHECK (to_date >= from_date),
  CONSTRAINT fk_sl_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_sl_decider FOREIGN KEY (decided_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE session_replacements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  original_user_id BIGINT UNSIGNED NOT NULL,
  replacement_user_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  decided_by BIGINT UNSIGNED NOT NULL,
  decided_at DATETIME NOT NULL,
  KEY ix_sr_session (session_id),
  CONSTRAINT fk_sr_session FOREIGN KEY (session_id) REFERENCES therapy_sessions(id),
  CONSTRAINT fk_sr_orig FOREIGN KEY (original_user_id) REFERENCES users(id),
  CONSTRAINT fk_sr_repl FOREIGN KEY (replacement_user_id) REFERENCES users(id),
  CONSTRAINT fk_sr_by FOREIGN KEY (decided_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
