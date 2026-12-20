-- Phase 7a bis : internat — facturation (forfait mensuel ou jours de présence), rapports aux parents relus, personnel et planning d'activités.

-- Nouvelle catégorie de catalogue (compte de produit 7067, ajouté par seed:base ; référentiel simplifié à valider).
ALTER TABLE service_catalog
  DROP CONSTRAINT ck_sc_cat,
  ADD CONSTRAINT ck_sc_cat CHECK (category IN ('INSCRIPTION','SCOLARITE','MENSUALITE','THERAPIE','RESTAURATION','TRANSPORT','ACTIVITE','INTERNAT'));

-- Paramètres de facturation d'une admission : FORFAIT = prix mensuel fixe ; JOURS = prix par nuit de présence, facturé le mois écoulé.
CREATE TABLE boarding_billing (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admission_id BIGINT UNSIGNED NOT NULL,
  mode VARCHAR(7) NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  payer_id BIGINT UNSIGNED NOT NULL,
  unit_price BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_bb_adm (admission_id),
  CONSTRAINT ck_bb_mode CHECK (mode IN ('FORFAIT','JOURS')),
  CONSTRAINT ck_bb_price CHECK (unit_price IS NULL OR unit_price > 0),
  CONSTRAINT fk_bb_adm FOREIGN KEY (admission_id) REFERENCES boarding_admissions(id),
  CONSTRAINT fk_bb_service FOREIGN KEY (service_id) REFERENCES service_catalog(id),
  CONSTRAINT fk_bb_payer FOREIGN KEY (payer_id) REFERENCES payers(id),
  CONSTRAINT fk_bb_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une facturation par admission et par mois : génération idempotente (brouillons de facture, jamais émis automatiquement).
CREATE TABLE boarding_billing_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admission_id BIGINT UNSIGNED NOT NULL,
  period CHAR(7) NOT NULL,
  mode VARCHAR(7) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price BIGINT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_bbr (admission_id, period),
  CONSTRAINT fk_bbr_adm FOREIGN KEY (admission_id) REFERENCES boarding_admissions(id),
  CONSTRAINT fk_bbr_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rapports destinés aux parents : rédigés par un éducateur, relus par une AUTRE personne habilitée, puis publiés par un acte motivé.
CREATE TABLE boarding_reports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  admission_id BIGINT UNSIGNED NOT NULL,
  child_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  content_enc TEXT NOT NULL,
  status VARCHAR(9) NOT NULL DEFAULT 'BROUILLON',
  author_id BIGINT UNSIGNED NOT NULL,
  submitted_at DATETIME NULL,
  validated_by BIGINT UNSIGNED NULL,
  validated_at DATETIME NULL,
  published_by BIGINT UNSIGNED NULL,
  published_at DATETIME NULL,
  publish_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_br_uuid (uuid),
  KEY ix_br_adm (admission_id, period_end),
  KEY ix_br_antenne (antenne_id, status),
  CONSTRAINT ck_br_status CHECK (status IN ('BROUILLON','SOUMIS','VALIDE')),
  CONSTRAINT ck_br_period CHECK (period_end >= period_start),
  CONSTRAINT ck_br_reviewer CHECK (validated_by IS NULL OR validated_by <> author_id),
  CONSTRAINT ck_br_valid CHECK (status <> 'VALIDE' OR (validated_by IS NOT NULL AND validated_at IS NOT NULL)),
  CONSTRAINT ck_br_pub CHECK (published_at IS NULL OR (status = 'VALIDE' AND published_by IS NOT NULL AND publish_reason IS NOT NULL)),
  CONSTRAINT fk_br_adm FOREIGN KEY (admission_id) REFERENCES boarding_admissions(id),
  CONSTRAINT fk_br_child FOREIGN KEY (child_id) REFERENCES children(id),
  CONSTRAINT fk_br_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_br_author FOREIGN KEY (author_id) REFERENCES users(id),
  CONSTRAINT fk_br_validator FOREIGN KEY (validated_by) REFERENCES users(id),
  CONSTRAINT fk_br_publisher FOREIGN KEY (published_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE boarding_report_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  report_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(8) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_brl (report_id, id),
  CONSTRAINT ck_brl_action CHECK (action IN ('SUBMIT','VALIDATE','RETURN','PUBLISH')),
  CONSTRAINT fk_brl_report FOREIGN KEY (report_id) REFERENCES boarding_reports(id),
  CONSTRAINT fk_brl_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personnel d'internat : planning et pointage (jour / nuit).
CREATE TABLE boarding_staff_shifts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  shift_date DATE NOT NULL,
  shift_type VARCHAR(4) NOT NULL,
  status VARCHAR(7) NOT NULL DEFAULT 'PREVU',
  recorded_by BIGINT UNSIGNED NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_bss_uuid (uuid),
  UNIQUE KEY uq_bss (user_id, shift_date, shift_type),
  KEY ix_bss_antenne (antenne_id, shift_date),
  CONSTRAINT ck_bss_type CHECK (shift_type IN ('JOUR','NUIT')),
  CONSTRAINT ck_bss_status CHECK (status IN ('PREVU','PRESENT','ABSENT')),
  CONSTRAINT fk_bss_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_bss_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_bss_rec FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Planning d'activités de l'internat (aucune donnée d'enfant).
CREATE TABLE boarding_activities (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  antenne_id BIGINT UNSIGNED NOT NULL,
  activity_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  title VARCHAR(150) NOT NULL,
  description VARCHAR(500) NULL,
  leader_id BIGINT UNSIGNED NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'PLANIFIE',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_bact_uuid (uuid),
  KEY ix_bact (antenne_id, activity_date),
  CONSTRAINT ck_bact_status CHECK (status IN ('PLANIFIE','ANNULE')),
  CONSTRAINT ck_bact_time CHECK (end_time > start_time),
  CONSTRAINT fk_bact_antenne FOREIGN KEY (antenne_id) REFERENCES antennes(id),
  CONSTRAINT fk_bact_leader FOREIGN KEY (leader_id) REFERENCES users(id),
  CONSTRAINT fk_bact_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
