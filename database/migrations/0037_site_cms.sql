-- Phase 9 : CMS du site public. Pages libres (identité de la page : adresse, libellé, photo de bandeau) et menu éditable (ordre, sous-menus, visibilité).
-- Le texte des pages reste dans site_content (versions, publication à deux personnes) ; ces tables ne portent que la structure. Contraintes préfixées *_cms_*.

CREATE TABLE site_pages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  slug VARCHAR(60) NOT NULL,
  label VARCHAR(100) NOT NULL,
  banner_photo VARCHAR(40) NULL,
  banner_intro VARCHAR(200) NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  retired_at DATETIME NULL,
  UNIQUE KEY uq_cms_page_uuid (uuid),
  UNIQUE KEY uq_cms_page_slug (slug),
  -- adresse : minuscules, chiffres et tirets (comparaison binaire : la collation du texte ignore la casse)
  CONSTRAINT ck_cms_page_slug CHECK (CAST(slug AS BINARY) REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$'),
  -- une page du socle ne se retire jamais
  CONSTRAINT ck_cms_page_system CHECK (is_system = 0 OR retired_at IS NULL),
  CONSTRAINT fk_cms_page_author FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO site_pages (uuid, slug, label, banner_photo, banner_intro, is_system, created_at, updated_at) VALUES
  (UUID(), 'accueil',      'Accueil',                     NULL,                        NULL, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'presentation', 'Présentation',                'batiment',                  'Un centre dédié aux enfants présentant des troubles du neurodéveloppement et à leurs familles.', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'programmes',   'Programmes et services',      'therapie',                  'Éducation, suivi psychologique, thérapies et activités.', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'admission',    'Admission et préinscription', 'accompagnement-individuel', 'Les étapes pour inscrire votre enfant.', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'contact',      'Contact',                     'accompagnement',            'Une question ? Écrivez-nous ou prenez rendez-vous.', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP());

CREATE TABLE site_menu_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  parent_id BIGINT UNSIGNED NULL,
  kind VARCHAR(6) NOT NULL,
  target VARCHAR(60) NULL,
  label VARCHAR(60) NOT NULL,
  position INT NOT NULL DEFAULT 0,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_cms_menu_uuid (uuid),
  KEY ix_cms_menu_order (parent_id, position),
  CONSTRAINT ck_cms_menu_kind CHECK (kind IN ('PAGE','SYSTEM','GROUP')),
  -- une rubrique (GROUP) n'a pas de cible et reste à la racine ; une entrée PAGE ou SYSTEM a une cible
  CONSTRAINT ck_cms_menu_shape CHECK ((kind = 'GROUP' AND target IS NULL AND parent_id IS NULL) OR (kind IN ('PAGE','SYSTEM') AND target IS NOT NULL)),
  CONSTRAINT fk_cms_menu_parent FOREIGN KEY (parent_id) REFERENCES site_menu_items(id),
  CONSTRAINT fk_cms_menu_author FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menu initial : celui qui était écrit dans le gabarit du site
INSERT INTO site_menu_items (uuid, kind, target, label, position, created_at, updated_at) VALUES
  (UUID(), 'SYSTEM', 'home',         'Accueil',                     1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'PAGE',   'presentation', 'Présentation',                2, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'PAGE',   'programmes',   'Programmes et services',      3, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'PAGE',   'admission',    'Admission et préinscription', 4, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'SYSTEM', 'news',         'Actualités',                  5, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'SYSTEM', 'antennes',     'Antennes',                    6, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (UUID(), 'SYSTEM', 'contact',      'Contact',                     7, UTC_TIMESTAMP(), UTC_TIMESTAMP());
