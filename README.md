# EDUCARE CI

Plateforme de gestion d'un établissement spécialisé dans l'accompagnement éducatif, scolaire, psychologique et thérapeutique d'enfants avec troubles du neurodéveloppement (Côte d'Ivoire).

> **Statut : Phase 0 — conception.** Aucun code applicatif. Les documents de `docs/` sont en attente de validation.
> **Aucune donnée réelle d'enfant ne doit être saisie** (ni en test) tant que la validation juridique de l'hébergement n'est pas obtenue (voir `docs/security-policy.md`, §Conformité).

## Périmètre

Monolithe PHP modulaire (MVC), MySQL/MariaDB, Bootstrap 5, PWA, compatible hébergement mutualisé cPanel.
Modules : administration, enfants, dossier individuel, suivi comportemental, thérapies, scolaire, planning, portail parents, finances & comptabilité, personnel, transport & restauration, communication, rapports.

## Documentation

| Document | Contenu |
|---|---|
| [CLAUDE.md](CLAUDE.md) | Règles de travail pour Claude Code |
| [docs/functional-specifications.md](docs/functional-specifications.md) | Spécifications fonctionnelles |
| [docs/technical-architecture.md](docs/technical-architecture.md) | Architecture technique |
| [docs/database-design.md](docs/database-design.md) | Modèle de données |
| [docs/permissions-matrix.md](docs/permissions-matrix.md) | Rôles et permissions |
| [docs/security-policy.md](docs/security-policy.md) | Sécurité, conformité, risques |
| [docs/deployment-guide.md](docs/deployment-guide.md) | Déploiement cPanel |
| [docs/development-roadmap.md](docs/development-roadmap.md) | Feuille de route |
| [docs/open-questions.md](docs/open-questions.md) | Décisions à valider |

## Prérequis (développement)

PHP ≥ 8.2 (extensions : pdo_mysql, mbstring, intl, sodium, gd, zip, fileinfo, openssl), Composer 2, MySQL 8 / MariaDB 10.6+.
