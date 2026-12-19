-- Présences scolaires. Pas de motif libre : un motif d'absence peut révéler une donnée de santé.
CREATE TABLE class_group_staff (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  class_group_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_cgs (class_group_id, user_id),
  CONSTRAINT fk_cgs_group FOREIGN KEY (class_group_id) REFERENCES classes_groups(id),
  CONSTRAINT fk_cgs_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  class_group_id BIGINT UNSIGNED NOT NULL,
  att_date DATE NOT NULL,
  taken_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_as_uuid (uuid),
  UNIQUE KEY uq_as_day (class_group_id, att_date),
  CONSTRAINT fk_as_group FOREIGN KEY (class_group_id) REFERENCES classes_groups(id),
  CONSTRAINT fk_as_user FOREIGN KEY (taken_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendances (
  session_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(8) NOT NULL,
  minutes_late SMALLINT UNSIGNED NULL,
  PRIMARY KEY (session_id, child_id),
  CONSTRAINT ck_att_status CHECK (status IN ('PRESENT','ABSENT','RETARD','EXCUSE')),
  CONSTRAINT fk_att_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id),
  CONSTRAINT fk_att_child FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
