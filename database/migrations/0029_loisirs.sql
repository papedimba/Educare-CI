-- Phase 7d : loisirs. Activités et événements (sorties, fêtes, sport, ateliers ludiques), inscriptions, autorisation parentale, présences.
-- Pas de facturation ici (question ouverte Q29). Pas de texte libre sur l'enfant : aucune donnée de santé.

CREATE TABLE leisure_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  kind VARCHAR(10) NOT NULL,
  event_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  location VARCHAR(150) NULL,
  description VARCHAR(500) NULL,
  capacity SMALLINT UNSIGNED NOT NULL,
  needs_authorization TINYINT(1) NOT NULL DEFAULT 1,
  status VARCHAR(8) NOT NULL DEFAULT 'PLANIFIE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_lei_e_uuid (uuid),
  KEY ix_lei_e_date (antenne_id, event_date),
  CONSTRAINT ck_lei_e_kind CHECK (kind IN ('SORTIE','FETE','SPORT','ATELIER','AUTRE')),
  CONSTRAINT ck_lei_e_status CHECK (status IN ('PLANIFIE','ANNULE')),
  CONSTRAINT ck_lei_e_time CHECK (end_time > start_time),
  CONSTRAINT ck_lei_e_cap CHECK (capacity BETWEEN 1 AND 500),
  CONSTRAINT fk_lei_e_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_lei_e_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leisure_event_staff (
  event_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (event_id, user_id),
  CONSTRAINT fk_lei_s_event FOREIGN KEY (event_id) REFERENCES leisure_events(id),
  CONSTRAINT fk_lei_s_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Autorisation parentale : consignée par le personnel, rattachée à un lien responsable-enfant actif avec autorité parentale (vérifié par le service).
CREATE TABLE leisure_registrations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  event_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'INSCRIT',
  active_key TINYINT NULL DEFAULT 1,
  authorization_status VARCHAR(10) NOT NULL DEFAULT 'EN_ATTENTE',
  authorization_link_id BIGINT UNSIGNED NULL,
  authorization_by BIGINT UNSIGNED NULL,
  authorization_at DATETIME NULL,
  registered_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_lei_r_uuid (uuid),
  UNIQUE KEY uq_lei_r_active (event_id, child_id, active_key),
  KEY ix_lei_r_child (child_id, status),
  CONSTRAINT ck_lei_r_status CHECK ((status = 'INSCRIT' AND active_key IS NOT NULL) OR (status = 'ANNULE' AND active_key IS NULL)),
  CONSTRAINT ck_lei_r_auth CHECK (authorization_status IN ('EN_ATTENTE','OBTENUE','REFUSEE')),
  CONSTRAINT ck_lei_r_auth_ev CHECK (authorization_status = 'EN_ATTENTE' OR (authorization_link_id IS NOT NULL AND authorization_by IS NOT NULL AND authorization_at IS NOT NULL)),
  CONSTRAINT fk_lei_r_event FOREIGN KEY (event_id) REFERENCES leisure_events(id),
  CONSTRAINT fk_lei_r_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_lei_r_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_lei_r_link FOREIGN KEY (authorization_link_id) REFERENCES child_guardians(id),
  CONSTRAINT fk_lei_r_authby FOREIGN KEY (authorization_by) REFERENCES users(id),
  CONSTRAINT fk_lei_r_user FOREIGN KEY (registered_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leisure_attendance (
  registration_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  status VARCHAR(7) NOT NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  CONSTRAINT ck_lei_a_status CHECK (status IN ('PRESENT','ABSENT')),
  CONSTRAINT fk_lei_a_reg FOREIGN KEY (registration_id) REFERENCES leisure_registrations(id),
  CONSTRAINT fk_lei_a_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
SELECT cg.id, 'portal.leisure.view', 1, UTC_TIMESTAMP() FROM child_guardians cg
WHERE cg.valid_to IS NULL AND cg.has_parental_authority = 1
  AND NOT EXISTS (SELECT 1 FROM guardian_permissions gp WHERE gp.child_guardian_id = cg.id AND gp.permission_code = 'portal.leisure.view' AND gp.valid_to IS NULL);
