-- Phase 7f bis (décisions Q31) : formations parentales gratuites ou payantes (brouillon de facture, catégorie ACTIVITE) et lien de connexion facultatif.
ALTER TABLE coaching_workshops ADD COLUMN fee BIGINT NOT NULL DEFAULT 0 AFTER capacity;
ALTER TABLE coaching_workshops ADD COLUMN connection_url VARCHAR(255) NULL AFTER location;
ALTER TABLE coaching_workshops ADD CONSTRAINT ck_cch_w_fee CHECK (fee >= 0);
ALTER TABLE coaching_registrations ADD COLUMN invoice_id BIGINT UNSIGNED NULL AFTER registered_by;
ALTER TABLE coaching_registrations ADD CONSTRAINT fk_cch_r_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id)
