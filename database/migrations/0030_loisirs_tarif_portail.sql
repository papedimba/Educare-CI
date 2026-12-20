-- Phase 7d bis (décisions Q29) : événements payants (brouillon de facture, catégorie ACTIVITE) et inscription par les parents depuis le portail.
ALTER TABLE leisure_events ADD COLUMN fee BIGINT NOT NULL DEFAULT 0 AFTER capacity;
ALTER TABLE leisure_events ADD CONSTRAINT ck_lei_e_fee CHECK (fee >= 0);
ALTER TABLE leisure_registrations ADD COLUMN invoice_id BIGINT UNSIGNED NULL AFTER authorization_at;
ALTER TABLE leisure_registrations ADD COLUMN registered_via VARCHAR(6) NOT NULL DEFAULT 'STAFF' AFTER registered_by;
ALTER TABLE leisure_registrations ADD CONSTRAINT fk_lei_r_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id);
ALTER TABLE leisure_registrations ADD CONSTRAINT ck_lei_r_via CHECK (registered_via IN ('STAFF','PORTAL'));

INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
SELECT cg.id, 'portal.leisure.register', 1, UTC_TIMESTAMP() FROM child_guardians cg
WHERE cg.valid_to IS NULL AND cg.has_parental_authority = 1
  AND NOT EXISTS (SELECT 1 FROM guardian_permissions gp WHERE gp.child_guardian_id = cg.id AND gp.permission_code = 'portal.leisure.register' AND gp.valid_to IS NULL);
