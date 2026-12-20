-- Phase 7e bis (décisions Q30) : partage d'un rapport de mission validé aux parents des enfants concernés (extrait, acte motivé, retirable).
ALTER TABLE school_mission_reports ADD COLUMN parent_visible TINYINT(1) NOT NULL DEFAULT 0 AFTER return_reason;
ALTER TABLE school_mission_reports ADD COLUMN share_reason VARCHAR(255) NULL AFTER parent_visible;
ALTER TABLE school_mission_reports ADD COLUMN shared_by BIGINT UNSIGNED NULL AFTER share_reason;
ALTER TABLE school_mission_reports ADD COLUMN shared_at DATETIME NULL AFTER shared_by;
ALTER TABLE school_mission_reports ADD CONSTRAINT ck_sch_r_share CHECK (parent_visible = 0 OR (status = 'VALIDE' AND share_reason IS NOT NULL AND shared_by IS NOT NULL AND shared_at IS NOT NULL));
ALTER TABLE school_mission_reports ADD CONSTRAINT fk_sch_r_sharer FOREIGN KEY (shared_by) REFERENCES users(id);

INSERT INTO guardian_permissions (child_guardian_id, permission_code, granted, valid_from)
SELECT cg.id, 'portal.intervention.view', 1, UTC_TIMESTAMP() FROM child_guardians cg
WHERE cg.valid_to IS NULL AND cg.has_parental_authority = 1
  AND NOT EXISTS (SELECT 1 FROM guardian_permissions gp WHERE gp.child_guardian_id = cg.id AND gp.permission_code = 'portal.intervention.view' AND gp.valid_to IS NULL);
