-- Phase 4b : fournisseurs, dépenses (approbation à quatre yeux puis décaissement), transferts entre comptes financiers, clôtures de caisse.
-- Montants en BIGINT (unité mineure). Aucune suppression de ces données.
CREATE TABLE suppliers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  contact VARCHAR(160) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sup_uuid (uuid),
  UNIQUE KEY uq_sup_name (antenne_id, name),
  CONSTRAINT fk_sup_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une dépense est la facture d'un fournisseur : comptabilisée à l'approbation (charge / 401), puis soldée par décaissements.
CREATE TABLE expenses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  category VARCHAR(20) NOT NULL,
  reference VARCHAR(80) NULL,
  expense_date DATE NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  paid_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'DEMANDEE',
  requested_by BIGINT UNSIGNED NOT NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  refusal_reason VARCHAR(255) NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  idempotency_key VARCHAR(64) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_exp_uuid (uuid),
  UNIQUE KEY uq_exp_idem (idempotency_key),
  KEY ix_exp_antenne (antenne_id, status),
  CONSTRAINT ck_exp_status CHECK (status IN ('DEMANDEE','APPROUVEE','PAYEE','REFUSEE')),
  CONSTRAINT ck_exp_amount CHECK (amount > 0),
  CONSTRAINT ck_exp_paid CHECK (paid_total <= amount),
  CONSTRAINT ck_exp_four_eyes CHECK (decided_by IS NULL OR decided_by <> requested_by),
  CONSTRAINT ck_exp_entry CHECK (status NOT IN ('APPROUVEE','PAYEE') OR journal_entry_id IS NOT NULL),
  CONSTRAINT fk_exp_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_exp_sup FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_exp_req FOREIGN KEY (requested_by) REFERENCES users(id),
  CONSTRAINT fk_exp_dec FOREIGN KEY (decided_by) REFERENCES users(id),
  CONSTRAINT fk_exp_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE expense_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  expense_id BIGINT UNSIGNED NOT NULL,
  financial_account_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  paid_by BIGINT UNSIGNED NOT NULL,
  paid_at DATETIME NOT NULL,
  journal_entry_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(64) NULL,
  UNIQUE KEY uq_ep_uuid (uuid),
  UNIQUE KEY uq_ep_idem (idempotency_key),
  KEY ix_ep_expense (expense_id),
  CONSTRAINT ck_ep_amount CHECK (amount > 0),
  CONSTRAINT fk_ep_exp FOREIGN KEY (expense_id) REFERENCES expenses(id),
  CONSTRAINT fk_ep_fa FOREIGN KEY (financial_account_id) REFERENCES financial_accounts(id),
  CONSTRAINT fk_ep_user FOREIGN KEY (paid_by) REFERENCES users(id),
  CONSTRAINT fk_ep_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE financial_transfers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  from_account_id BIGINT UNSIGNED NOT NULL,
  to_account_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  journal_entry_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(64) NULL,
  UNIQUE KEY uq_tr_uuid (uuid),
  UNIQUE KEY uq_tr_idem (idempotency_key),
  CONSTRAINT ck_tr_amount CHECK (amount > 0),
  CONSTRAINT ck_tr_diff CHECK (from_account_id <> to_account_id),
  CONSTRAINT fk_tr_from FOREIGN KEY (from_account_id) REFERENCES financial_accounts(id),
  CONSTRAINT fk_tr_to FOREIGN KEY (to_account_id) REFERENCES financial_accounts(id),
  CONSTRAINT fk_tr_user FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_tr_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Clôture de caisse : comptage physique contre solde théorique ; un écart exige une explication. Aucune écriture automatique d'écart.
CREATE TABLE cash_closings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  financial_account_id BIGINT UNSIGNED NOT NULL,
  closing_date DATE NOT NULL,
  expected_balance BIGINT NOT NULL,
  counted_amount BIGINT UNSIGNED NOT NULL,
  difference BIGINT NOT NULL,
  note VARCHAR(255) NULL,
  closed_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_cc_uuid (uuid),
  UNIQUE KEY uq_cc_day (financial_account_id, closing_date),
  CONSTRAINT ck_cc_note CHECK (difference = 0 OR (note IS NOT NULL AND CHAR_LENGTH(note) >= 5)),
  CONSTRAINT fk_cc_fa FOREIGN KEY (financial_account_id) REFERENCES financial_accounts(id),
  CONSTRAINT fk_cc_user FOREIGN KEY (closed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
