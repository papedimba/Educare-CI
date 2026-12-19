CREATE TABLE guardians (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  last_name VARCHAR(100) NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  phone VARCHAR(25) NULL,
  phone_alt VARCHAR(25) NULL,
  email VARCHAR(190) NULL,
  address VARCHAR(255) NULL,
  profession VARCHAR(120) NULL,
  id_document_no TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_guardians_uuid (uuid),
  KEY ix_guardians_name (last_name, first_name),
  CONSTRAINT fk_guardians_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE child_guardians (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  relationship VARCHAR(30) NOT NULL,
  has_parental_authority TINYINT(1) NOT NULL DEFAULT 0,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  is_financial_responsible TINYINT(1) NOT NULL DEFAULT 0,
  restriction_note VARCHAR(500) NULL,
  active_key TINYINT NULL,
  valid_from DATETIME NOT NULL,
  valid_to DATETIME NULL,
  end_reason VARCHAR(500) NULL,
  UNIQUE KEY uq_cg2_uuid (uuid),
  UNIQUE KEY uq_cg2_active (child_id, guardian_id, active_key),
  KEY ix_cg2_guardian (guardian_id),
  CONSTRAINT ck_cg2_rel CHECK (relationship IN ('PERE','MERE','TUTEUR','GRAND_PARENT','FRATRIE','AUTRE')),
  CONSTRAINT fk_cg2_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_cg2_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE guardian_permissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  child_guardian_id BIGINT UNSIGNED NOT NULL,
  permission_code VARCHAR(60) NOT NULL,
  granted TINYINT(1) NOT NULL,
  granted_by BIGINT UNSIGNED NULL,
  valid_from DATETIME NOT NULL,
  valid_to DATETIME NULL,
  KEY ix_gp_link (child_guardian_id, valid_to),
  CONSTRAINT fk_gp_link FOREIGN KEY (child_guardian_id) REFERENCES child_guardians(id),
  CONSTRAINT fk_gp_user FOREIGN KEY (granted_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE emergency_contacts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(25) NOT NULL,
  relationship VARCHAR(60) NULL,
  priority TINYINT UNSIGNED NOT NULL DEFAULT 1,
  authorized_pickup TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_ec_uuid (uuid),
  KEY ix_ec_child (child_id, priority),
  CONSTRAINT fk_ec_child FOREIGN KEY (child_id) REFERENCES children(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
