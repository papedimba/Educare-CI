# EDUCARE CI

Plateforme de gestion d'un établissement spécialisé dans l'accompagnement éducatif, scolaire, psychologique et thérapeutique d'enfants avec troubles du neurodéveloppement (Côte d'Ivoire).

> **Statut : Phase 8 (habillage CESPSY) sur la Phase 7h (WhatsApp, validée) sur la Phase 7g (site public) sur la Phase 7f (coaching parental) sur la Phase 7e (interventions scolaires) sur la Phase 7d (loisirs) sur la Phase 7c (soutien scolaire) sur la Phase 7b (formation AESH) et la Phase 7a (Internat) sur la Phase 6 (sauvegardes chiffrées et restauration testée, maintenance, audit de sécurité, documentation d'exploitation) sur la Phase 5b (circuit de relecture des comptes rendus, réponses des parents, synthèses, tableau de bord de direction, notifications) sur la Phase 5 (portail parents : invitations, droits par responsable, consultation, demandes, messagerie, notifications, PWA) sur la Phase 4c (contrats, paie simplifiée, abonnements transport/restauration) sur la Phase 4b (dépenses, fournisseurs, transferts, clôture de caisse, rapports financiers) sur la Phase 4a (cœur financier : facturation, encaissements, trésorerie, comptabilité en partie double ; plan comptable simplifié à faire valider) sur la Phase 3 (3a socle clinique + 3b modèles d'évaluation, emplois du temps, notes/bulletins, rendez-vous, congés/remplacements, chronologie et échéances)** — équipe de suivi, dossier chiffré à visibilité contrôlée, PPA versionné, séances/planning, présences, bris de glace — sur la gestion des enfants (Phase 2) et le socle (Phase 1). Reste à faire en Phase 4 : RH, transport/restauration, dépenses, états financiers (voir `docs/development-roadmap.md`).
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

## Démarrage rapide (développement, données fictives uniquement)

```bash
composer install
cp .env.example .env            # renseigner DB_*, APP_ENV=local, APP_DEBUG=true
php bin/console keys:generate   # copier APP_KEY dans .env (et sauvegarder la clé hors du serveur)
php bin/console migrate
php bin/console seed:base
php bin/console user:create-superadmin admin@example.test "Admin"
php -S 127.0.0.1:8000 -t public
php bin/console health:check
```

## Tests

Créer deux bases vides et un utilisateur (ex. `educare_test`, `educare_mig`), puis adapter `phpunit.xml` si besoin :

```bash
vendor/bin/phpunit                       # tout
vendor/bin/phpunit --testsuite Unit      # sans base de données
```
Les suites Integration/Security **suppriment et recréent** le schéma de la base de test : ne jamais les pointer vers une base contenant des données.
