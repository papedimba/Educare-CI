-- Phase 5 : portail parents. Invitations, demandes, messagerie, notifications.
-- Aucun contenu clinique n'est jamais copié ici : les messages et demandes sont chiffrés (finalité « message »).

ALTER TABLE guardians ADD UNIQUE KEY uq_guardians_user (user_id);

CREATE TABLE guardian_invitations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_gi_uuid (uuid),
  UNIQUE KEY uq_gi_token (token_hash),
  KEY ix_gi_guardian (guardian_id, used_at),
  CONSTRAINT fk_gi_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  CONSTRAINT fk_gi_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE portal_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(12) NOT NULL,
  subject VARCHAR(160) NOT NULL,
  message_enc TEXT NOT NULL,
  preferred_at VARCHAR(60) NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'RECUE',
  response_enc TEXT NULL,
  handled_by BIGINT UNSIGNED NULL,
  handled_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_pr_uuid (uuid),
  KEY ix_pr_child (child_id, status),
  KEY ix_pr_guardian (guardian_id, created_at),
  CONSTRAINT ck_prq_kind CHECK (kind IN ('RDV','ATTESTATION','COORDONNEES','ABSENCE')),
  CONSTRAINT ck_prq_status CHECK (status IN ('RECUE','EN_COURS','TRAITEE','REFUSEE')),
  CONSTRAINT fk_prq_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_prq_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  CONSTRAINT fk_prq_user FOREIGN KEY (handled_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE message_threads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  guardian_id BIGINT UNSIGNED NOT NULL,
  service VARCHAR(12) NOT NULL,
  subject VARCHAR(160) NOT NULL,
  status VARCHAR(6) NOT NULL DEFAULT 'OPEN',
  last_message_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_mt_uuid (uuid),
  KEY ix_mt_child (child_id, status, last_message_at),
  KEY ix_mt_guardian (guardian_id, last_message_at),
  CONSTRAINT ck_mt_service CHECK (service IN ('SECRETARIAT','DIRECTION','PEDAGOGIE','SOIN','FINANCE')),
  CONSTRAINT ck_mt_status CHECK (status IN ('OPEN','CLOSED')),
  CONSTRAINT fk_mt_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_mt_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  thread_id BIGINT UNSIGNED NOT NULL,
  sender VARCHAR(8) NOT NULL,
  sender_user_id BIGINT UNSIGNED NOT NULL,
  body_enc TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  read_at DATETIME NULL,
  KEY ix_msg_thread (thread_id, id),
  CONSTRAINT ck_msg_sender CHECK (sender IN ('GUARDIAN','STAFF')),
  CONSTRAINT fk_msg_thread FOREIGN KEY (thread_id) REFERENCES message_threads(id),
  CONSTRAINT fk_msg_user FOREIGN KEY (sender_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- File d'attente + notifications du portail. Le contenu est générique (jamais de donnée de santé) ; le détail est dans le portail.
CREATE TABLE notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  channel VARCHAR(6) NOT NULL,
  subject VARCHAR(160) NOT NULL,
  body VARCHAR(500) NOT NULL,
  link VARCHAR(190) NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'PENDING',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  read_at DATETIME NULL,
  error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_notif_queue (channel, status, next_attempt_at),
  KEY ix_notif_user (user_id, channel, created_at),
  CONSTRAINT ck_notif_channel CHECK (channel IN ('PORTAL','EMAIL')),
  CONSTRAINT ck_notif_status CHECK (status IN ('PENDING','SENT','FAILED')),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
