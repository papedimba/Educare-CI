-- Phase 4a : catalogue, tarifs, payeurs, factures et avoirs. Montants BIGINT en unité mineure (XOF). Pas de TVA en v1 (régime à valider, B3).
CREATE TABLE payers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(10) NOT NULL,
  name VARCHAR(160) NOT NULL,
  contact VARCHAR(160) NULL,
  guardian_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_py_uuid (uuid),
  KEY ix_py_antenne (antenne_id, name),
  CONSTRAINT ck_py_type CHECK (type IN ('FAMILLE','EMPLOYEUR','ASSURANCE','ONG','AUTRE')),
  CONSTRAINT fk_py_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_catalog (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  code VARCHAR(30) NOT NULL,
  label VARCHAR(160) NOT NULL,
  category VARCHAR(15) NOT NULL,
  revenue_account_id BIGINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_sc_uuid (uuid),
  UNIQUE KEY uq_sc_code (code),
  CONSTRAINT ck_sc_cat CHECK (category IN ('INSCRIPTION','SCOLARITE','MENSUALITE','THERAPIE','RESTAURATION','TRANSPORT','ACTIVITE')),
  CONSTRAINT fk_sc_acc FOREIGN KEY (revenue_account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tarif d'un service pour une année scolaire ; antenne NULL = tarif général, une ligne antenne prime.
CREATE TABLE tariffs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  service_id BIGINT UNSIGNED NOT NULL,
  school_year_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NULL,
  antenne_key BIGINT UNSIGNED NOT NULL DEFAULT 0,
  amount BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_tf (service_id, school_year_id, antenne_key),
  CONSTRAINT fk_tf_service FOREIGN KEY (service_id) REFERENCES service_catalog(id),
  CONSTRAINT fk_tf_year FOREIGN KEY (school_year_id) REFERENCES school_years(id),
  CONSTRAINT fk_tf_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_tf_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  kind VARCHAR(7) NOT NULL DEFAULT 'FACTURE',
  number VARCHAR(30) NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'BROUILLON',
  antenne_id BIGINT UNSIGNED NOT NULL,
  school_year_id BIGINT UNSIGNED NULL,
  payer_id BIGINT UNSIGNED NOT NULL,
  issue_date DATE NULL,
  due_date DATE NULL,
  total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  paid_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  credited_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  credit_for_invoice_id BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NULL,
  idempotency_key VARCHAR(64) NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  issued_by BIGINT UNSIGNED NULL,
  issued_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_inv_uuid (uuid),
  UNIQUE KEY uq_inv_number (number),
  UNIQUE KEY uq_inv_idem (idempotency_key),
  KEY ix_inv_antenne (antenne_id, status, due_date),
  KEY ix_inv_payer (payer_id, status),
  CONSTRAINT ck_inv_kind CHECK (kind IN ('FACTURE','AVOIR')),
  CONSTRAINT ck_inv_status CHECK (status IN ('BROUILLON','EMISE','ANNULEE')),
  CONSTRAINT ck_inv_issued CHECK (status <> 'EMISE' OR (number IS NOT NULL AND issue_date IS NOT NULL AND total > 0)),
  CONSTRAINT ck_inv_settled CHECK (paid_total + credited_total <= total),
  CONSTRAINT ck_inv_credit CHECK ((kind = 'AVOIR') = (credit_for_invoice_id IS NOT NULL)),
  CONSTRAINT fk_inv_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_inv_year FOREIGN KEY (school_year_id) REFERENCES school_years(id),
  CONSTRAINT fk_inv_payer FOREIGN KEY (payer_id) REFERENCES payers(id),
  CONSTRAINT fk_inv_credit FOREIGN KEY (credit_for_invoice_id) REFERENCES invoices(id),
  CONSTRAINT fk_inv_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_inv_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  line_no SMALLINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  description VARCHAR(200) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price BIGINT UNSIGNED NOT NULL,
  discount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  line_total BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_il (invoice_id, line_no),
  CONSTRAINT ck_il_qty CHECK (qty > 0),
  CONSTRAINT ck_il_total CHECK (discount <= qty * unit_price AND line_total = qty * unit_price - discount),
  CONSTRAINT fk_il_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id),
  CONSTRAINT fk_il_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_il_service FOREIGN KEY (service_id) REFERENCES service_catalog(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
