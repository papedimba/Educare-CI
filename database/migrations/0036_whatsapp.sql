-- Phase 7h : notifications WhatsApp (canal supplémentaire du portail parents). Consentement vérifié par code, messages à gabarit
-- générique (aucune donnée d'enfant), statut « remis » uniquement sur confirmation signée du prestataire. Contraintes *_wha_*.

CREATE TABLE whatsapp_consents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  phone_enc TEXT NOT NULL,
  phone_hash CHAR(64) NOT NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'PENDING',
  active_key TINYINT NULL DEFAULT 1,
  code_hash CHAR(64) NULL,
  code_expires_at DATETIME NULL,
  code_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  activated_at DATETIME NULL,
  revoked_at DATETIME NULL,
  revoked_reason VARCHAR(7) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_wha_c_uuid (uuid),
  UNIQUE KEY uq_wha_c_active (guardian_id, active_key),
  KEY ix_wha_c_phone (phone_hash, status),
  CONSTRAINT ck_wha_c_status CHECK ((status = 'PENDING' AND active_key IS NOT NULL AND activated_at IS NULL AND revoked_at IS NULL)
    OR (status = 'ACTIVE' AND active_key IS NOT NULL AND activated_at IS NOT NULL AND revoked_at IS NULL)
    OR (status = 'REVOKED' AND active_key IS NULL AND revoked_at IS NOT NULL AND revoked_reason IS NOT NULL)),
  CONSTRAINT ck_wha_c_reason CHECK (revoked_reason IS NULL OR revoked_reason IN ('PARENT','STOP','STAFF','EXPIRE')),
  CONSTRAINT fk_wha_c_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  CONSTRAINT fk_wha_c_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- File d'envoi + suivi de remise. SENT = accepté par le prestataire ; DELIVERED/READ = confirmé par webhook signé uniquement.
CREATE TABLE whatsapp_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  consent_id BIGINT UNSIGNED NOT NULL,
  notification_id BIGINT UNSIGNED NULL,
  kind VARCHAR(12) NOT NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'QUEUED',
  provider_message_id VARCHAR(120) NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL,
  error VARCHAR(120) NULL,
  sent_at DATETIME NULL,
  delivered_at DATETIME NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_wha_m_uuid (uuid),
  UNIQUE KEY uq_wha_m_provider (provider_message_id),
  KEY ix_wha_m_queue (status, next_attempt_at),
  KEY ix_wha_m_consent (consent_id, created_at),
  CONSTRAINT ck_wha_m_kind CHECK (kind IN ('NOTIFICATION','CODE')),
  CONSTRAINT ck_wha_m_status CHECK (status IN ('QUEUED','SENT','DELIVERED','READ','FAILED')),
  CONSTRAINT ck_wha_m_proof CHECK (status NOT IN ('SENT','DELIVERED','READ') OR provider_message_id IS NOT NULL),
  CONSTRAINT ck_wha_m_delivered CHECK (status <> 'DELIVERED' OR delivered_at IS NOT NULL),
  CONSTRAINT ck_wha_m_read CHECK (status <> 'READ' OR read_at IS NOT NULL),
  CONSTRAINT fk_wha_m_consent FOREIGN KEY (consent_id) REFERENCES whatsapp_consents(id),
  CONSTRAINT fk_wha_m_notif FOREIGN KEY (notification_id) REFERENCES notifications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
