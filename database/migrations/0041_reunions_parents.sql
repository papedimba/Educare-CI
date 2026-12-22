-- Réunions collectives des parents (une antenne, ou une classe de l'antenne) et réponses des responsables.
CREATE TABLE parent_meetings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  class_group_id BIGINT UNSIGNED NULL,
  title VARCHAR(150) NOT NULL,
  location VARCHAR(150) NOT NULL DEFAULT '',
  description VARCHAR(1000) NOT NULL DEFAULT '',
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'PLANIFIEE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_parent_meetings_uuid (uuid),
  KEY ix_parent_meetings_antenne (antenne_id, starts_at),
  CONSTRAINT fk_pm_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_pm_group FOREIGN KEY (class_group_id) REFERENCES classes_groups(id),
  CONSTRAINT fk_pm_user FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT ck_pm_times CHECK (ends_at > starts_at),
  CONSTRAINT ck_pm_status CHECK (status IN ('PLANIFIEE', 'ANNULEE'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parent_meeting_responses (
  meeting_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  response VARCHAR(3) NOT NULL,
  responded_at DATETIME NOT NULL,
  PRIMARY KEY (meeting_id, guardian_id),
  CONSTRAINT fk_pmr_meeting FOREIGN KEY (meeting_id) REFERENCES parent_meetings(id),
  CONSTRAINT fk_pmr_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  CONSTRAINT ck_pmr_response CHECK (response IN ('OUI', 'NON'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
