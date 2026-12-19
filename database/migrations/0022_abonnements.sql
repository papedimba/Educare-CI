-- Phase 4c : abonnements transport et restauration, facturés chaque mois en BROUILLONS (jamais émis automatiquement).
CREATE TABLE child_subscriptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  payer_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  unit_price BIGINT UNSIGNED NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'ACTIF',
  active_key TINYINT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_cs_uuid (uuid),
  UNIQUE KEY uq_cs_active (child_id, service_id, active_key),
  KEY ix_cs_antenne (antenne_id, status),
  CONSTRAINT ck_cs_status CHECK (status IN ('ACTIF','TERMINE')),
  CONSTRAINT ck_cs_dates CHECK (end_date IS NULL OR end_date >= start_date),
  CONSTRAINT ck_cs_price CHECK (unit_price IS NULL OR unit_price > 0),
  CONSTRAINT ck_cs_active CHECK ((status = 'ACTIF' AND active_key = 1) OR (status = 'TERMINE' AND active_key IS NULL)),
  CONSTRAINT fk_cs_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_cs_service FOREIGN KEY (service_id) REFERENCES service_catalog(id),
  CONSTRAINT fk_cs_payer FOREIGN KEY (payer_id) REFERENCES payers(id),
  CONSTRAINT fk_cs_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_cs_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une facturation par abonnement et par mois : rend la génération mensuelle idempotente.
CREATE TABLE subscription_billing (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subscription_id BIGINT UNSIGNED NOT NULL,
  period CHAR(7) NOT NULL,
  invoice_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sb (subscription_id, period),
  CONSTRAINT fk_sb_sub FOREIGN KEY (subscription_id) REFERENCES child_subscriptions(id),
  CONSTRAINT fk_sb_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
