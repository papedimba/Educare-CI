-- Phase 7g : site public. Contenus (pages fixes + actualités) publiés à deux personnes ; demandes publiques (contact, préinscription, rendez-vous)
-- placées en file de modération : aucune écriture dans les dossiers enfants. Contraintes préfixées *_pub_*.

ALTER TABLE antennes ADD COLUMN public_listed TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

CREATE TABLE site_content (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  kind VARCHAR(4) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  title VARCHAR(150) NOT NULL,
  summary VARCHAR(300) NULL,
  body TEXT NOT NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'BROUILLON',
  live_key VARCHAR(120) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  published_by BIGINT UNSIGNED NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_pub_c_uuid (uuid),
  UNIQUE KEY uq_pub_c_live (kind, live_key),
  KEY ix_pub_c_list (kind, status, published_at),
  CONSTRAINT ck_pub_c_kind CHECK (kind IN ('PAGE','NEWS')),
  CONSTRAINT ck_pub_c_status CHECK (status IN ('BROUILLON','PUBLIE','ARCHIVE')),
  -- une version publiée a un publicateur différent de l'auteur, et une seule version publiée par page (live_key)
  CONSTRAINT ck_pub_c_publish CHECK ((status = 'BROUILLON' AND published_by IS NULL AND published_at IS NULL AND live_key IS NULL)
    OR (status = 'PUBLIE' AND published_by IS NOT NULL AND published_by <> created_by AND published_at IS NOT NULL AND live_key = slug)
    OR (status = 'ARCHIVE' AND published_by IS NOT NULL AND published_by <> created_by AND published_at IS NOT NULL AND live_key IS NULL)),
  CONSTRAINT fk_pub_c_author FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_pub_c_publisher FOREIGN KEY (published_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demandes reçues du public : coordonnées et message chiffrés ; consentement obligatoire ; traitement manuel.
CREATE TABLE public_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  kind VARCHAR(14) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  payload_enc TEXT NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'NOUVELLE',
  consent_at DATETIME NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  handled_by BIGINT UNSIGNED NULL,
  handled_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_pub_r_uuid (uuid),
  KEY ix_pub_r_list (antenne_id, status, created_at),
  KEY ix_pub_r_ip (ip_hash, created_at),
  CONSTRAINT ck_pub_r_kind CHECK (kind IN ('CONTACT','PREINSCRIPTION','RDV')),
  CONSTRAINT ck_pub_r_status CHECK ((status = 'NOUVELLE' AND handled_by IS NULL AND handled_at IS NULL) OR (status IN ('EN_COURS','TRAITEE','REJETEE') AND handled_by IS NOT NULL AND handled_at IS NOT NULL)),
  CONSTRAINT fk_pub_r_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_pub_r_user FOREIGN KEY (handled_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tentatives (anti-abus) : empreinte d'IP salée, jamais l'adresse ; purgées avec les demandes.
CREATE TABLE site_form_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) NOT NULL,
  outcome VARCHAR(8) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_pub_a_ip (ip_hash, created_at),
  CONSTRAINT ck_pub_a_outcome CHECK (outcome IN ('ACCEPTE','BOT','LIMITE','DOUBLON','INVALIDE'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
