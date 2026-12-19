-- Emplois du temps hebdomadaires, notes/appréciations de période, bulletins.
CREATE TABLE timetable_slots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  class_group_id BIGINT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  room_id BIGINT UNSIGNED NULL,
  staff_id BIGINT UNSIGNED NULL,
  subject VARCHAR(80) NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_tt_uuid (uuid),
  KEY ix_tt_group (class_group_id, weekday, start_time),
  KEY ix_tt_staff (staff_id, weekday, start_time),
  KEY ix_tt_room (room_id, weekday, start_time),
  CONSTRAINT ck_tt_weekday CHECK (weekday BETWEEN 1 AND 7),
  CONSTRAINT ck_tt_time CHECK (end_time > start_time),
  CONSTRAINT fk_tt_group FOREIGN KEY (class_group_id) REFERENCES classes_groups(id),
  CONSTRAINT fk_tt_room FOREIGN KEY (room_id) REFERENCES rooms(id),
  CONSTRAINT fk_tt_staff FOREIGN KEY (staff_id) REFERENCES users(id),
  CONSTRAINT fk_tt_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Note de période : valeur entière en centièmes (aucun flottant) ; la note est facultative (appréciation seule possible).
CREATE TABLE school_grades (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  class_group_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  subject VARCHAR(80) NOT NULL,
  period CHAR(2) NOT NULL,
  score_x100 INT UNSIGNED NULL,
  max_x100 INT UNSIGNED NOT NULL DEFAULT 2000,
  comment_enc TEXT NULL,
  graded_by BIGINT UNSIGNED NOT NULL,
  graded_at DATETIME NOT NULL,
  UNIQUE KEY uq_sg_uuid (uuid),
  UNIQUE KEY uq_sg_unique (child_id, class_group_id, subject, period),
  KEY ix_sg_group (class_group_id, period),
  CONSTRAINT ck_sg_period CHECK (period IN ('T1','T2','T3')),
  CONSTRAINT ck_sg_score CHECK (score_x100 IS NULL OR score_x100 <= max_x100),
  CONSTRAINT ck_sg_max CHECK (max_x100 > 0),
  CONSTRAINT fk_sg_group FOREIGN KEY (class_group_id) REFERENCES classes_groups(id),
  CONSTRAINT fk_sg_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_sg_user FOREIGN KEY (graded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_cards (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  school_year_id BIGINT UNSIGNED NOT NULL,
  class_group_id BIGINT UNSIGNED NOT NULL,
  period CHAR(2) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'BROUILLON',
  appreciation_enc TEXT NULL,
  validated_by BIGINT UNSIGNED NULL,
  validated_at DATETIME NULL,
  published_by BIGINT UNSIGNED NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_rc_uuid (uuid),
  UNIQUE KEY uq_rc_unique (child_id, school_year_id, period),
  CONSTRAINT ck_rc_period CHECK (period IN ('T1','T2','T3')),
  CONSTRAINT ck_rc_status CHECK (status IN ('BROUILLON','VALIDE')),
  -- un bulletin non validé ne peut jamais être publié aux parents
  CONSTRAINT ck_rc_publish CHECK (published_at IS NULL OR status = 'VALIDE'),
  CONSTRAINT fk_rc_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_rc_year FOREIGN KEY (school_year_id) REFERENCES school_years(id),
  CONSTRAINT fk_rc_group FOREIGN KEY (class_group_id) REFERENCES classes_groups(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
