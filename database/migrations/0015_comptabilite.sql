-- Phase 4a : comptabilité en partie double. Montants en BIGINT (unité mineure ; XOF = 1). Aucune suppression.
-- Référentiel : plan SYSCOHADA révisé SIMPLIFIÉ et NON VALIDÉ par un expert-comptable (voir docs/open-questions.md B3).
CREATE TABLE accounting_fiscal_years (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  label VARCHAR(40) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'OUVERT',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_fy_uuid (uuid),
  UNIQUE KEY uq_fy_label (label),
  CONSTRAINT ck_fy_status CHECK (status IN ('OUVERT','CLOTURE')),
  CONSTRAINT ck_fy_dates CHECK (end_date > start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_periods (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fiscal_year_id BIGINT UNSIGNED NOT NULL,
  month TINYINT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'OUVERTE',
  closed_by BIGINT UNSIGNED NULL,
  closed_at DATETIME NULL,
  UNIQUE KEY uq_ap_month (fiscal_year_id, month),
  KEY ix_ap_dates (start_date, end_date),
  CONSTRAINT ck_acp_status CHECK (status IN ('OUVERTE','CLOTUREE')),
  CONSTRAINT fk_acp_fy FOREIGN KEY (fiscal_year_id) REFERENCES accounting_fiscal_years(id),
  CONSTRAINT fk_acp_user FOREIGN KEY (closed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(12) NOT NULL,
  label VARCHAR(160) NOT NULL,
  class TINYINT UNSIGNED NOT NULL,
  type VARCHAR(10) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  allow_manual_posting TINYINT(1) NOT NULL DEFAULT 1,
  referentiel_version VARCHAR(40) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_acc_code (code),
  CONSTRAINT ck_acc_class CHECK (class BETWEEN 1 AND 9),
  CONSTRAINT ck_acc_type CHECK (type IN ('BILAN','GESTION','TIERS','TRESORERIE'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(6) NOT NULL,
  label VARCHAR(80) NOT NULL,
  kind VARCHAR(2) NOT NULL,
  UNIQUE KEY uq_jr_code (code),
  CONSTRAINT ck_jr_kind CHECK (kind IN ('VT','BQ','CA','OD','AN'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comptes utilisés par la comptabilisation automatique (rôle -> compte).
CREATE TABLE posting_accounts (
  role_code VARCHAR(30) NOT NULL PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  CONSTRAINT fk_pa_acc FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Écritures IMMUABLES dès leur création (pas de brouillon persisté) : correction par contrepassation uniquement.
CREATE TABLE journal_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  journal_id BIGINT UNSIGNED NOT NULL,
  fiscal_year_id BIGINT UNSIGNED NOT NULL,
  period_id BIGINT UNSIGNED NOT NULL,
  entry_no INT UNSIGNED NOT NULL,
  entry_date DATE NOT NULL,
  label VARCHAR(200) NOT NULL,
  antenne_id BIGINT UNSIGNED NULL,
  source_type VARCHAR(30) NOT NULL,
  source_id VARCHAR(40) NULL,
  reversal_of_id BIGINT UNSIGNED NULL,
  total_debit BIGINT UNSIGNED NOT NULL,
  total_credit BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_je_uuid (uuid),
  UNIQUE KEY uq_je_no (journal_id, fiscal_year_id, entry_no),
  UNIQUE KEY uq_je_reversal (reversal_of_id),
  KEY ix_je_source (source_type, source_id),
  KEY ix_je_date (entry_date),
  KEY ix_je_antenne (antenne_id, entry_date),
  CONSTRAINT ck_je_balanced CHECK (total_debit = total_credit AND total_debit > 0),
  CONSTRAINT fk_je_journal FOREIGN KEY (journal_id) REFERENCES journals(id),
  CONSTRAINT fk_je_fy FOREIGN KEY (fiscal_year_id) REFERENCES accounting_fiscal_years(id),
  CONSTRAINT fk_je_period FOREIGN KEY (period_id) REFERENCES accounting_periods(id),
  CONSTRAINT fk_je_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_je_rev FOREIGN KEY (reversal_of_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_je_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal_entry_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entry_id BIGINT UNSIGNED NOT NULL,
  line_no SMALLINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  debit BIGINT UNSIGNED NOT NULL DEFAULT 0,
  credit BIGINT UNSIGNED NOT NULL DEFAULT 0,
  label VARCHAR(200) NULL,
  third_party_type VARCHAR(10) NULL,
  third_party_id BIGINT UNSIGNED NULL,
  UNIQUE KEY uq_jl_line (entry_id, line_no),
  KEY ix_jl_account (account_id, entry_id),
  CONSTRAINT ck_jl_side CHECK ((debit = 0) <> (credit = 0)),
  CONSTRAINT fk_jl_entry FOREIGN KEY (entry_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_jl_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
