-- Phase 4a : trésorerie. Un paiement n'est CONFIRME qu'après encaissement réel ; Mobile Money/en ligne : confirmation du prestataire uniquement.
CREATE TABLE financial_accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(12) NOT NULL,
  name VARCHAR(120) NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  balance BIGINT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_fa_uuid (uuid),
  UNIQUE KEY uq_fa_name (antenne_id, name),
  CONSTRAINT ck_fa_type CHECK (type IN ('CAISSE','BANQUE','MOBILE_MONEY')),
  CONSTRAINT fk_fa_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_fa_acc FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  receipt_no VARCHAR(30) NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  payer_id BIGINT UNSIGNED NOT NULL,
  financial_account_id BIGINT UNSIGNED NOT NULL,
  method VARCHAR(12) NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  allocated_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  refunded_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  received_at DATETIME NOT NULL,
  status VARCHAR(10) NOT NULL,
  confirmation_source VARCHAR(16) NULL,
  provider VARCHAR(30) NULL,
  provider_ref VARCHAR(80) NULL,
  idempotency_key VARCHAR(64) NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_pay_uuid (uuid),
  UNIQUE KEY uq_pay_receipt (receipt_no),
  UNIQUE KEY uq_pay_idem (idempotency_key),
  UNIQUE KEY uq_pay_provider (provider, provider_ref),
  KEY ix_pay_antenne (antenne_id, received_at),
  KEY ix_pay_payer (payer_id),
  CONSTRAINT ck_pay_method CHECK (method IN ('ESPECES','VIREMENT','CHEQUE','MOBILE_MONEY','EN_LIGNE')),
  CONSTRAINT ck_pay_status CHECK (status IN ('EN_ATTENTE','CONFIRME','ECHOUE','ANNULE')),
  CONSTRAINT ck_pay_amount CHECK (amount > 0),
  CONSTRAINT ck_pay_alloc CHECK (allocated_total + refunded_total <= amount),
  -- jamais de Mobile Money / paiement en ligne « confirmé » sans confirmation du prestataire
  CONSTRAINT ck_pay_remote CHECK (method NOT IN ('MOBILE_MONEY','EN_LIGNE') OR status <> 'CONFIRME' OR (confirmation_source = 'PRESTATAIRE' AND provider_ref IS NOT NULL)),
  CONSTRAINT ck_pay_confirmed CHECK (status <> 'CONFIRME' OR (receipt_no IS NOT NULL AND confirmation_source IS NOT NULL)),
  CONSTRAINT fk_pay_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_pay_payer FOREIGN KEY (payer_id) REFERENCES payers(id),
  CONSTRAINT fk_pay_fa FOREIGN KEY (financial_account_id) REFERENCES financial_accounts(id),
  CONSTRAINT fk_pay_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_pay_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_allocations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id BIGINT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_pal_payment (payment_id),
  KEY ix_pal_invoice (invoice_id),
  CONSTRAINT ck_pal_amount CHECK (amount > 0),
  CONSTRAINT fk_pal_pay FOREIGN KEY (payment_id) REFERENCES payments(id),
  CONSTRAINT fk_pal_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id),
  CONSTRAINT fk_pal_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remboursement : porte uniquement sur la part non allouée d'un paiement ; quatre yeux (approbateur différent du demandeur).
CREATE TABLE refunds (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  payment_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'DEMANDE',
  requested_by BIGINT UNSIGNED NOT NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  idempotency_key VARCHAR(64) NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_rf_uuid (uuid),
  UNIQUE KEY uq_rf_idem (idempotency_key),
  KEY ix_rf_payment (payment_id),
  CONSTRAINT ck_rf_status CHECK (status IN ('DEMANDE','PAYE','REFUSE')),
  CONSTRAINT ck_rf_amount CHECK (amount > 0),
  CONSTRAINT ck_rf_four_eyes CHECK (decided_by IS NULL OR decided_by <> requested_by),
  CONSTRAINT fk_rf_pay FOREIGN KEY (payment_id) REFERENCES payments(id),
  CONSTRAINT fk_rf_req FOREIGN KEY (requested_by) REFERENCES users(id),
  CONSTRAINT fk_rf_dec FOREIGN KEY (decided_by) REFERENCES users(id),
  CONSTRAINT fk_rf_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Grand livre de trésorerie : append-only.
CREATE TABLE financial_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  financial_account_id BIGINT UNSIGNED NOT NULL,
  direction VARCHAR(3) NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  occurred_at DATETIME NOT NULL,
  source_type VARCHAR(20) NOT NULL,
  source_id VARCHAR(40) NOT NULL,
  balance_after BIGINT NOT NULL,
  KEY ix_ft_account (financial_account_id, id),
  UNIQUE KEY uq_ft_source (source_type, source_id),
  CONSTRAINT ck_ft_dir CHECK (direction IN ('IN','OUT')),
  CONSTRAINT ck_ft_amount CHECK (amount > 0),
  CONSTRAINT fk_ft_fa FOREIGN KEY (financial_account_id) REFERENCES financial_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
