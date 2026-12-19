# Feuille de route — EDUCARE CI

Version 0.1. Estimations d'effort **indicatives** (jours de développement assisté, relecture comprise), à ajuster après la Phase 1.

## Principes
- Chaque phase = branche(s) dédiée(s), tests exécutés réellement, rapport de fin de phase.
- Rien n'est « terminé » sans tests (auth, permissions, isolation antenne, confidentialité parent-enfant, finance quand pertinent).
- Aucune donnée réelle avant levée de R1 (`security-policy.md`).

## Phase 0 — Cadrage (en cours)
Livrables : CLAUDE.md, README, 9 documents `docs/`. **Sortie** : validation de la conception + réponses aux questions bloquantes B1–B5 (`open-questions.md`).

## Phase 1 — Socle technique (≈ 15–20 j)
1.1 Audit de l'environnement Likuid (§1 du guide de déploiement) — préalable.
1.2 Squelette : `composer.json`, autoload, Env/Config, Request/Response, Router, Container, gestion d'erreurs, logs.
1.3 PDO + migrateur (`schema_migrations`, checksum) + migrations 0001–0003 (organisation, utilisateurs, rôles, permissions, antennes, audit).
1.4 Authentification : login, verrouillage, sessions, reset mot de passe, MFA TOTP, changement obligatoire.
1.5 RBAC + périmètre antenne + `ScopeFilter` + middleware + AuditLogger.
1.6 Layout Bootstrap 5 mobile-first, navigation par rôle, dashboard initial, administration (antennes, utilisateurs, rôles, années scolaires, salles, groupes).
1.7 CI locale : PHPUnit 11.5, lint 8.2, `composer audit`, MariaDB de test.
Tests clés : auth, brute force, CSRF, XSS, permissions, isolation antennes.
**Critères de sortie** : connexion MFA fonctionnelle, CRUD admin avec audit, couverture des tests de sécurité du socle, `health:check` vert.

## Phase 2 — Enfants (≈ 12–15 j)
Préinscription/admission/inscription/réinscription, enfants, responsables et droits (`child_guardians`, `guardian_permissions`), contacts d'urgence, documents privés (upload sécurisé), affectation d'antenne, transferts et historique, matricule.
Tests : IDOR enfants, transfert (historique + droits), documents privés.

## Phase 3 — Accompagnement et suivi (≈ 20–25 j)
Équipe de prise en charge, dossier individuel, évaluations (modèles), PPA versionné, ABC/observations, thérapies/séances/comptes rendus (validation + addenda), bilans, scolaire (classes, emplois du temps, présences, bulletins), planning/RDV avec détection de conflits, chiffrement applicatif des champs C4, journal des accès sensibles, bris de glace.
Tests : confidentialité (visibilité T3), chiffrement/rotation de clé, conflits de planning concurrents.

## Phase 4 — Administration et finances (≈ 30–40 j) — la plus risquée
4.1 Personnel, congés, planning RH.
4.2 Transport, restauration.
4.3 Catalogue, tarifs, tarification perso, facturation, avoirs, récurrence.
4.4 Encaissements, allocations, reçus, remboursements, idempotence, interface `PaymentProvider` + provider manuel.
4.5 Dépenses, fournisseurs, comptes financiers, transferts, clôture de caisse, rapprochement.
4.6 Comptabilité : plan comptable validé, journaux, écritures, règles de comptabilisation, validation/contrepassation, périodes/exercices, grand livre, balance, états, exports, `accounting:verify`.
4.7 Rapports financiers.
Prérequis : validation du référentiel SYSCOHADA/régime de l'établissement par un expert-comptable (B3).
Tests : facturation, paiements partiels/anticipés, remboursement, équilibre, concurrence (double soumission), clôture, immutabilité.

## Phase 5 — Portail parents (≈ 15–20 j)
Comptes et invitations, MFA recommandée, multi-enfants, droits par responsable, consultation (présences, RDV, suivis partagés, documents, factures, reçus), demandes de RDV et administratives, messagerie, notifications (portail + e-mail), paiement en ligne **si** prestataire choisi (B4) sinon différé, PWA (manifest, service worker sans cache de données).
Tests : parent A ne voit jamais l'enfant de B ; responsable restreint ; contenu non partagé invisible ; téléchargement par lien signé.

## Phase 6 — Exploitation et déploiement (≈ 10–15 j)
Rapports/statistiques/exports (peuvent être livrés progressivement dès les phases précédentes), tests complets et responsive (Playwright), audit de sécurité, optimisation, sauvegardes + test de restauration, documentation, procédure d'incident, préparation cPanel, déploiement contrôlé sur données fictives, **go/no-go données réelles** conditionné aux critères §6 de `security-policy.md`.

## Jalons de validation
| Jalon | Validation attendue |
|---|---|
| J0 | Conception Phase 0 + B1–B5 |
| J1 | Démo socle (auth + admin) |
| J2 | Démo enfants/transferts |
| J3 | Démo dossier clinique + confidentialité |
| J4 | Démo cycle facture → paiement → écriture → balance |
| J5 | Démo portail avec 2 familles fictives |
| J6 | Audit sécurité + go/no-go |

## Dépendances externes critiques
Avis juridique/ARTCI (R1) · expert-comptable (R5) · choix prestataire Mobile Money/SMS (B4) · réponses de Likuid (R7).
