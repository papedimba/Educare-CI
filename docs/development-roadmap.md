# Feuille de route — EDUCARE CI

Version 0.1. Estimations d'effort **indicatives** (jours de développement assisté, relecture comprise), à ajuster après la Phase 1.

## Principes
- Chaque phase = branche(s) dédiée(s), tests exécutés réellement, rapport de fin de phase.
- Rien n'est « terminé » sans tests (auth, permissions, isolation antenne, confidentialité parent-enfant, finance quand pertinent).
- Aucune donnée réelle avant levée de R1 (`security-policy.md`).

## Phase 0 — Cadrage (en cours)
Livrables : CLAUDE.md, README, 9 documents `docs/`. **Sortie** : validation de la conception + réponses aux questions bloquantes B1–B5 (`open-questions.md`).

## Phase 1 — Socle technique (≈ 15–20 j) — VALIDÉE
1.1 Audit de l'environnement Likuid (§1 du guide de déploiement) — préalable.
1.2 Squelette : `composer.json`, autoload, Env/Config, Request/Response, Router, Container, gestion d'erreurs, logs.
1.3 PDO + migrateur (`schema_migrations`, checksum) + migrations 0001–0003 (organisation, utilisateurs, rôles, permissions, antennes, audit).
1.4 Authentification : login, verrouillage, sessions, reset mot de passe, MFA TOTP, changement obligatoire.
1.5 RBAC + périmètre antenne + `ScopeFilter` + middleware + AuditLogger.
1.6 Layout Bootstrap 5 mobile-first, navigation par rôle, dashboard initial, administration (antennes, utilisateurs, rôles, années scolaires, salles, groupes).
1.7 CI locale : PHPUnit 11.5, lint 8.2, `composer audit`, MariaDB de test.
Tests clés : auth, brute force, CSRF, XSS, permissions, isolation antennes.
**Critères de sortie** : connexion MFA fonctionnelle, CRUD admin avec audit, couverture des tests de sécurité du socle, `health:check` vert.

**Réalisé** : tout ce qui précède sauf les points ci-dessous.

**Non réalisé / limites de la Phase 1 (à traiter ou à décider)** :
- Audit de l'environnement Likuid (1.1) : non fait, en attente de B2.
- Tests exécutés sous PHP **8.3.6** uniquement ; la compatibilité 8.2 est vérifiée par recherche statique de constructions ≥ 8.3 et par `composer.json` (`platform.php = 8.2.0`), pas par exécution sous 8.2. À ajouter en CI.
- Pas de mailer SMTP : `LogMailer` (développement) écrit dans un fichier et **refuse de fonctionner en production**. La réinitialisation de mot de passe par e-mail n'est donc pas utilisable en production avant l'ajout de PHPMailer.
- MFA : saisie manuelle de la clé ou lien `otpauth://` ; pas de QR code (aucune bibliothèque ajoutée).
- `audit_logs` est append-only **par convention applicative** : pas de triggers (privilège à confirmer, B2) et pas de compte BD sans `DELETE`.
- Gestion de la politique « mot de passe expiré » et notification de verrouillage : non faites.
- Services et classes/groupes : CRUD simple ; pas encore de désactivation en cascade ni de contrôle d'usage.
- Pas de test navigateur automatisé dans le dépôt : le parcours complet (connexion → changement de mot de passe → 2FA → administration) a été joué manuellement via Playwright pendant le développement, sans violation CSP.
- PWA, i18n multi-langues, rotation de logs, sauvegardes : prévus en phases suivantes.

## Phase 2 — Enfants (≈ 12–15 j) — IMPLÉMENTÉE (revue en attente)
**Livré** : migrations 0004–0006 ; enfants (matricule `CESPSY-MEPS25-CRNNNN` séquentiel verrouillé (préfixe commun, numéro continu ; les anciens `EC-…` sont conservés), doublon d'identité refusé avec message générique) ; parcours d'admission à transitions contrôlées et motifs obligatoires (INSCRIT uniquement par inscription) ; inscription / réinscription par année et classe (validées par antenne) ; responsables légaux (pièce d'identité chiffrée et masquée, un seul principal, droits du portail historisés, clôture motivée) ; contacts d'urgence ; documents privés chiffrés au repos (hors DocumentRoot, `finfo` + extension, 5 Mo, intégrité sha256, journal d'accès) ; transferts inter-antennes à quatre yeux (demandé par l'origine, approuvé par l'accueil) avec historique ; droits Phase 2 versionnés dans le seeder.
**Décisions** : les rôles cliniques/éducatifs n'ont **aucun** accès aux enfants avant la Phase 3 (moindre privilège, limité à l'équipe de suivi) ; les consentements (tables + UI) sont reportés à la Phase 5 ; les droits du portail sont stockés et historisés mais appliqués en Phase 5.
**Limites connues** : (1) l'approbateur de l'antenne d'accueil voit, avant approbation, matricule, nom, origine et motif (périmètre élargi minimal, nécessaire à la décision) ; (2) le message de doublon confirme qu'une identité existe déjà ailleurs ; (3) pas d'antivirus sur les fichiers téléversés (à évaluer sur l'hébergeur) ; (4) pas de pagination/recherche avancée des responsables liables (300 premiers du périmètre) ; (5) l'export/impression de la fiche enfant n'est pas fait ; (6) tests exécutés sur PHP 8.3 uniquement.
Tests : IDOR enfants/responsables/documents/transferts, transfert (historique + droits), documents privés (voir `tests/Integration/ChildrenTest.php`).
Préinscription/admission/inscription/réinscription, enfants, responsables et droits (`child_guardians`, `guardian_permissions`), contacts d'urgence, documents privés (upload sécurisé), affectation d'antenne, transferts et historique, matricule.
Tests : IDOR enfants, transfert (historique + droits), documents privés.

## Phase 3 — Accompagnement et suivi (≈ 20–25 j) — 3a (socle clinique) et 3b (modèles, scolaire, planning) IMPLÉMENTÉS (revue en attente)
**Livré (3a)** : migrations 0007–0010 ; équipe de prise en charge historisée (base de l'accès) ; dossier de suivi **chiffré** (observations, événements ABC, évaluations, bilans, comptes rendus de séance, données médicales) avec brouillon → validation immuable → addenda ; visibilité PRIVATE / TEAM / PARENT (partage au portail = acte explicite, motivé, journalisé, jamais pour le médical, garde-fou CHECK en base) ; supervision en lecture seule pour DG/directeur d'antenne (journalisée, jamais les notes privées ni les brouillons) ; données médicales sur motif obligatoire (journalisé) ; bris de glace (4 h, motif, lecture seule, relecture par un tiers) ; PPA versionné (une version active, archivage automatique, objectifs chiffrés, texte parents rédigé à part) ; séances et planning avec détection de conflits (professionnel, salle, enfant) sous verrous ordonnés ; présences scolaires par classe/groupe sans motif libre ; rotation des clés (`bin/console crypto:rotate`) .
**Livré (3b)** : migrations 0012–0014 ; **modèles d'évaluation** globaux et versionnés (une version active par nom, l'édition crée une nouvelle version, les évaluations rédigées conservent un instantané chiffré de leur grille ; critères échelle/texte/choix) ; **période de bilan** (début/fin) ; **emploi du temps hebdomadaire** par classe avec détection de conflits (classe, intervenant, salle) et **affectation du personnel aux classes** (comble le manque de la Phase 3a pour l'appel) ; **notes de période** T1/T2/T3 (entiers en centièmes, jamais de flottant, appréciations chiffrées, enseignant limité à ses classes) et **bulletins** (brouillon → validation qui verrouille les notes → publication aux parents motivée et journalisée, retrait possible ; contrainte SQL : jamais de publication d'un brouillon) ; **rendez-vous** (réunion parents, bilan, synthèse, administratif ; note chiffrée lisible des seuls organisateur/participants) ; **garde de planning partagée** (`PlanningGuard` : séances, rendez-vous, congés approuvés, sous verrous ordonnés utilisateurs → salles → enfants) ; **congés/absences** (type seul, sans motif de santé ; décision par un tiers du périmètre, jamais sur sa propre demande ; séances touchées listées) et **remplacement de séance** (le remplaçant doit être dans l'équipe de chaque enfant, tracé dans `session_replacements`) ; **chronologie** d'un enfant (jamais le médical ni les notes privées d'autrui) et **échéances** (revue de PPA ≤ 30 jours ou absente, dernier bilan validé > 180 jours ou absent ; le rappel « bilan » n'apparaît qu'à qui peut lire les bilans). Droits : grants v4 (voir `permissions-matrix.md` §9).
**Différé / ouvert** : notification de la direction lors d'un bris de glace (aujourd'hui : journal d'audit + écran de relecture ; nécessite SMTP) ; signature des écrits ; disponibilités hebdomadaires récurrentes du personnel (seuls les congés datés sont gérés) ; recoupement de l'emploi du temps hebdomadaire avec les séances datées (deux référentiels indépendants pour l'instant) ; demandes de rendez-vous par les parents (Phase 5, colonne `requested_by_guardian_id` prête) ; barème de note autre que /20 (la colonne `max_x100` existe, l'UI fixe 20) ; moyennes/rangs et édition PDF des bulletins ; jours fériés.
**Limites connues** : (1) un responsable pédagogique ou directeur d'antenne (`careteam.manage`) peut s'affecter lui-même à une équipe : l'action est auditée (`careteam.added`, drapeau `self`) mais pas bloquée — **décision de l'utilisateur : laisser tel quel** ; (2) les titres d'écrits sont chiffrés, donc non triables/recherchables côté SQL ; (3) la rotation ne couvre que le contenu clinique (documents, pièces d'identité, MFA, notes de rendez-vous, notes scolaires : à traiter) ; (4) pas de plafond de séances par jour ni de gestion des jours fériés ; (5) la détection de conflits est testée avec deux connexions réelles (verrou de ligne), pas sous forte charge ; (6) les droits des parents ne sont pas appliqués avant la Phase 5 ; (7) tests sur PHP 8.3 uniquement.
Tests : `tests/Integration/CareTest.php`, `SessionConcurrencyTest.php`, `SeederUpgradeTest.php`, `PlanningTest.php`, `TemplatesTest.php`, `SchoolTest.php`, `FollowUpTest.php`.
**Limites connues (3b)** : (1) les congés se comparent par dates UTC (Abidjan = UTC+0, sans effet aujourd'hui) ; (2) un congé approuvé n'annule pas automatiquement les séances déjà planifiées : elles sont listées pour remplacement manuel ; (3) un bulletin sans appréciation générale peut être validé (au moins une note ou appréciation de matière est exigée) ; (4) la chronologie plafonne à 200 écrits et 200 séances ; (5) les créneaux hebdomadaires ne tiennent pas compte des congés ; (6) tests sur PHP 8.3 uniquement.
Équipe de prise en charge, dossier individuel, évaluations (modèles), PPA versionné, ABC/observations, thérapies/séances/comptes rendus (validation + addenda), bilans, scolaire (classes, emplois du temps, présences, bulletins), planning/RDV avec détection de conflits, chiffrement applicatif des champs C4, journal des accès sensibles, bris de glace.
Tests : confidentialité (visibilité T3), chiffrement/rotation de clé, conflits de planning concurrents.

## Phase 4 — Administration et finances (≈ 30–40 j) — la plus risquée — 4a et 4b validées, 4c IMPLÉMENTÉE (revue en attente)
**4c livré** : contrats du personnel (un seul actif, historique conservé) ; paie **simplifiée** (une paie par antenne et par mois, retenues et charges patronales SAISIES, préparation par le comptable, validation par une autre personne qui comptabilise 661/421/431, paiement du net depuis un compte financier sans solde négatif) ; abonnements transport et restauration par enfant (chaque responsable gère sa seule catégorie) et génération mensuelle de BROUILLONS de facture, un par payeur, une seule fois par abonnement et par mois, jamais émis automatiquement. `accounting:verify` rapproche 421/431 et les totaux de paie.
**4c différé** : barèmes ITS/CNPS/FDFP calculés (à valider avec un cabinet de paie), bulletins de paie PDF, prorata des entrées/sorties en cours de mois, primes et avances structurées, paiement des organismes sociaux (OD manuelle d'ici là), pointage transport/cantine (présences, menus, tournées), facturation des abonnements au prorata, génération automatique par cron (`invoices:generate`), immutabilité par triggers de la paie validée (garantie par l'application et des contraintes CHECK).
**4b livré** : fournisseurs ; dépenses = factures fournisseurs (saisie → approbation par une autre personne, comptabilisée charge/401 → décaissements partiels ou totaux depuis un compte financier, jamais de solde négatif) ; transferts entre comptes d'une même antenne ; clôture de caisse en comptage à l'aveugle (un écart exige une explication, aucune écriture d'écart automatique) ; rapports financiers (balance âgée des impayés, encaissements par mode, dépenses par catégorie, position de trésorerie) avec export CSV protégé contre l'injection de formules et journalisé. `accounting:verify` rapproche aussi le compte 401.
**4b différé** : RH et paie (4.1, compte 661/421/431), transport et restauration (4.2), états financiers SYSCOHADA et exports comptables (après validation B3), écriture d'écart de caisse, dépenses récurrentes, pièces jointes de dépenses, remboursement d'un décaissement/annulation d'une dépense approuvée (correction par OD manuelle d'ici là), rapprochement bancaire, transferts inter-antennes, catégories de dépenses configurables (3 catégories fixes 604/605/622).
**Périmètre livré en 4a** : catalogue et tarifs (par année et par antenne), payeurs, factures (brouillon → émise, numérotation sans trou) et avoirs, encaissements (espèces, virement, chèque, Mobile Money, en ligne), affectations partielles ou anticipées, reçus, remboursements à quatre yeux, comptes financiers (caisse, banque, Mobile Money) avec grand livre de trésorerie, interface `PaymentProvider` + provider manuel, comptabilité en partie double (plan comptable **simplifié, à valider**, journaux VT/BQ/CA/OD/AN, écritures immuables y compris par triggers SQL, contrepassation des écritures manuelles, exercices et périodes, grand livre, balance), idempotence des créations, `bin/console accounting:verify`.
**Différé (à planifier avec validation explicite)** : 4.1 personnel/RH, 4.2 transport et restauration, dépenses, fournisseurs, transferts entre comptes, clôture de caisse, rapprochement bancaire, états financiers et exports, 4.7 rapports, récurrence de facturation, TVA (régime à valider, B3), tarification personnalisée par enfant (remises manuelles par ligne en attendant), annulation d'une affectation, remboursement de la part déjà affectée (l'avoir ne porte que sur la part non encaissée, le remboursement que sur la part non affectée), endpoint webhook (`webhook_events`), réouverture d'une période (quatre yeux), nuance du chèque impayé, tests de concurrence sur affectation/remboursement (verrous posés, non testés en parallèle), clôture réelle (refusée tant que le référentiel n'est pas validé).
Plan initial complet :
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

**Périmètre livré en Phase 5 (5a) : implémenté, en attente de revue.** Invitation/activation (jeton à usage unique), multi-enfants, droits par responsable appliqués côté serveur, consultation (présences, RDV, suivis partagés, bulletins publiés, documents par lien signé, factures et reçus), demandes (RDV, attestation, coordonnées, absence) avec traitement et réponse motivée, messagerie par enfant/service, notifications portail + e-mail (file SQL, `notifications:send`), PWA sans cache.
**Différé** : paiement en ligne (B4), pièces jointes de messagerie, création directe d'un RDV depuis une demande, notification de bris de glace, SMS/WhatsApp, préférences de notification, filtrage des fils par service, suppression/anonymisation de compte parent, MFA obligatoire (décision : recommandée).

## Phase 5b — Circuit des comptes rendus, échanges parents, synthèses, direction (issue du cahier des charges CESPSY) — IMPLÉMENTÉE (revue en attente)
Compte rendu de séance structuré (brouillon → soumission → relecture par un **autre** professionnel habilité : validation ou renvoi motivé ; contrainte SQL `validated_by ≠ author_id`), publication aux parents (acte distinct, journalisé), lecture + confirmation de lecture + réponses/évolution à domicile/signalements des parents (droit `portal.followups.reply`, réponses chiffrées, visibles du seul parent auteur et du personnel), notifications du personnel (file de relecture, historique `/notifications`, préférence e-mail), synthèse périodique factuelle par enfant (semaine/mois/trimestre/année, accès journalisé, aucun diagnostic automatique), tableau de bord de direction (`/direction`, agrégats limités au périmètre, finances seulement avec `reports.finance`), rôles `responsable_departement` et `assistant_direction`. Traçabilité : `docs/cahier-des-charges-ecarts.md`.
**Différé** : notifications « séance programmée / réunion / paiement », pièces jointes, modules AESH / internat / loisirs / interventions scolaires / coaching, site public, SMS/WhatsApp, notion de « département » (aujourd'hui rôle + antenne), `crypto:rotate` pour les finalités `school`/`appointment`/`message`.

## Phase 6 — Exploitation et déploiement (≈ 10–15 j)
Rapports/statistiques/exports (peuvent être livrés progressivement dès les phases précédentes), tests complets et responsive (Playwright), audit de sécurité, optimisation, sauvegardes + test de restauration, documentation, procédure d'incident, préparation cPanel, déploiement contrôlé sur données fictives, **go/no-go données réelles** conditionné aux critères §6 de `security-policy.md`.

## Phase 6 — livrée (revue en attente)
Sauvegardes chiffrées + restauration réellement testée, rotation, mode maintenance, `health:check` étendu (migrations, déclencheurs, sauvegarde < 26 h, crons récents), audit de sécurité automatisé (223 routes) et interne documenté, passage responsive/accessibilité, mesure de performance indicative, documentation d'exploitation (runbook, incident, guides, go/no-go, réversibilité/licences/TCO/justification technique). **Non fait** : déploiement sur l'hébergement réel, audit externe, SMTP de production, recette utilisateur, TCO chiffré (devis requis), exports SYSCOHADA, export individuel d'un dossier enfant.

## Phase 7a — Module Internat — IMPLÉMENTÉE (revue en attente)
Admission/sortie, suivi quotidien chiffré (repas, sommeil, activités, transmissions, incidents, santé restreinte), appel du soir, partage aux parents contrôlé, vue parent, indicateurs de direction, rôle `surveillant_internat`. **Différé** : présence du personnel d'internat, planning d'activités, facturation automatique de l'internat, indicateurs structurés. **Modules restants** : formation AESH, soutien scolaire, loisirs, interventions scolaires, coaching parental (ordre à confirmer, Q21), site public, SMS/WhatsApp.

### Phase 7a bis — compléments Internat — IMPLÉMENTÉE (revue en attente)
Décisions Q26 : facturation **forfait mensuel et jours de présence** (catégorie `INTERNAT`, brouillons idempotents par admission et par mois, jours facturés le mois écoulé) ; rapports aux parents rédigés par les **éducateurs**, relus par **responsables/directeur** (relecteur ≠ auteur), publiés par acte motivé ; **présence du personnel d'internat** (planning jour/nuit + pointage) ; **planning d'activités**. **Différé** : durée de conservation du suivi quotidien (réponse non donnée), prorata d'entrée/sortie en forfait, émission automatique des factures, état financier de l'internat.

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

## Phase 7b — Formation AESH — IMPLÉMENTÉE (revue en attente)
Vagues, candidats, candidatures/admissions (capacité), cours, emploi du temps et présences, évaluations pondérées et notes en centièmes, stages/rapport/soutenance, résultat calculé puis validé à quatre yeux (seuil 10/20 à chaque volet), attestations numérotées et révocables, supports (liens https), suivi des paiements via brouillons de facture (catégorie Formation). **Différé** : fichiers de supports hébergés, jury avec plusieurs membres, rattrapage/session 2, attestation vérifiable publiquement (QR), échéancier de paiement par tranches, affectation de l'AESH diplômé auprès d'enfants (accès enfant « selon habilitation »), indicateurs de formation au tableau de direction.

## Phase 7c — Soutien scolaire — IMPLÉMENTÉE (revue en attente)
Constat : classes, présences, notes et bulletins existaient déjà (Phase 3b). Manque comblé : **ateliers de soutien** distincts des classes (un enfant reste dans sa classe et suit un ou plusieurs ateliers), intervenants, séances sans chevauchement, appel, objectifs individuels chiffrés partagés aux parents sur acte motivé, vue parent. **Différé** : notes/bulletins propres aux ateliers, emploi du temps récurrent (la facturation dédiée est **écartée** par décision Q28), indicateurs au tableau de direction.

## Phase 7d — Loisirs — IMPLÉMENTÉE (revue en attente)
Événements de loisirs par antenne (sortie, fête, sport, atelier ludique), encadrants, inscriptions avec capacité, autorisation parentale consignée par la direction, appel (présence refusée sans autorisation), vue parent des seules inscriptions de son enfant, notifications génériques (inscription, annulation). **Décisions Q29 appliquées (7d bis)** : tarif d'événement + brouillon de facture par inscription (catégorie ACTIVITE, compte 7066 à valider), inscription et annulation par les parents depuis le portail (valent autorisation). **Écartés par décision** : liste d'attente, autorisation signée/pièce jointe. **Différé** : photos/pièces jointes, récurrence, recoupement avec emplois du temps, avoir automatique à l'annulation d'un événement facturé.

## Phase 7e — Interventions scolaires — IMPLÉMENTÉE (revue en attente)
Établissements partenaires par antenne, missions (date, horaires, objectif), intervenants affectés, enfants concernés (facultatif), clôture par l'intervenant, rapport chiffré relu/validé par un autre (renvoi motivé), notifications, vue limitée aux missions de l'intervenant. **Différé** : partage aux parents ou à l'établissement partenaire, récurrence, conventions/contrats avec les établissements, pièces jointes, indicateurs de direction, facturation.

**7e bis (décisions Q30)** : partage motivé aux parents des enfants concernés (extrait), indicateurs de direction (missions, rapports à relire dont en retard > 7 jours, validés, partenaires actifs). **Reportés par décision** : conventions (en attente de la direction), récurrence (la duplication pourra la remplacer), durée de conservation (5 ans proposés, à confirmer par le référent protection des données, Q16).

## Phase 7f — Coaching parental — IMPLÉMENTÉE (revue en attente)
Accompagnement des familles (dossier par enfant, coach responsable, notes chiffrées, partage motivé aux parents) et formations parentales (planification, inscription par le personnel ou par le parent depuis le portail, capacité, appel). Rendez-vous : module existant. **Conservation 5 ans confirmée (Q31).** **Décisions Q31** : formations gratuites ou payantes (7f bis : tarif, brouillon de facture par inscription), lien de connexion facultatif (affichage seul, aucune visioconférence hébergée), pas de liste d'attente ; conservation 5 ans proposée (Q16), sans purge automatique. **Différé** : pièces jointes, récurrence, avoir automatique à l'annulation d'une formation facturée. **Modules restants** : site public, SMS/WhatsApp.

## Phase 7g — Site public — IMPLÉMENTÉE (revue en attente)
Pages fixes (accueil, présentation, programmes, admission, contact) et actualités en texte brut, publication à deux personnes, antennes affichées sur choix, formulaires de contact, préinscription et rendez-vous en file de modération, antispam, purge programmée. **Différé** : images, accusé de réception par e-mail (SMTP), domaine et textes (Q32), mentions légales. **Module restant** : SMS/WhatsApp.

## Phase 7h — WhatsApp — VALIDÉE (compte Meta à créer plus tard)
Notifications du portail doublées sur WhatsApp pour les responsables abonnés (consentement vérifié par code, retrait par STOP), gabarit générique sans variable, suivi de remise par webhook signé, supervision pour la direction. **Prérequis hors code** : compte WhatsApp Business, deux gabarits approuvés par Meta, webhook déclaré, validation du référent (Q33). **Différé** : réponses et messages libres, canal pour le personnel, SMS.

## Phase 8 — Habillage CESPSY — IMPLÉMENTÉE (revue en attente)

- **Objectif** : appliquer la charte du logo (vert, orange) et les maquettes fournies (site public, connexion, tableau de bord, accueil mobile, Espace Parents).
- **Fait** : thème global ; menu latéral du personnel (groupes : Enfants et suivi, Scolarité, Services, Finances, Familles et site, Personnel, Administration), barre du haut avec notifications, menu du bas sur mobile (Accueil, Enfants, Agenda, Alertes, Plus) ; tableau de bord ; connexion ; Espace Parents (bandeau, cartes) ; site public (bandeau de contact, en-tête, héros, bande de services, à propos, mission/vision/valeurs, services, chiffres, actualités, appel à l'action, pied de page) ; PWA : icônes PNG 192/512, couleur de thème.
- **Non repris des maquettes (décision de sécurité)** : diagnostic affiché (« TSA ») et répartition par diagnostic ; pourcentages inventés (progression, présence) ; photos d'enfants ; noms d'enfants fictifs. Un diagnostic ne s'affichera que s'il est partagé par un acte motivé (règle existante).
- **Différé** : photos et illustrations validées (droits à l'image), graphiques réels du tableau de bord direction à restyler, habillage fin des pages secondaires (elles héritent du thème et du gabarit), recherche globale, textes définitifs.

### Phase 8 bis — Graphiques de direction et Espace Parents

- **Direction** : séances sur six mois par statut, séances réalisées par spécialité (anneau), taux de réalisation (réalisées / programmées hors annulées), circuit des comptes rendus, finances (seulement avec `reports.finance`). Graphiques SVG générés par le serveur : aucune bibliothèque JavaScript (Chart.js non embarqué), compatible CSP stricte, lisible par lecteur d'écran (`role="img"`, titres). Agrégats uniquement, dans le périmètre d'antennes de l'acteur.
- **Espace Parents, page enfant** : aperçu du prochain rendez-vous (types visibles aux parents uniquement : réunion avec les parents, bilan), nombre de suivis partagés non lus, messages non lus, rubriques en tuiles selon les droits du lien. Le service applique lui-même les droits (indépendamment de la vue). Initiales à la place d'une photo.
- **Tests** : `Phase8Test` (5 tests) ; mutations vérifiées (périmètre d'antenne, filtre des types de rendez-vous, droit au niveau du service).
- **Différé** : évolution par enfant (objectifs) pour les parents — aucune donnée de progression chiffrée n'existe, aucune n'est inventée ; export des graphiques.

### Phase 8 ter — Espace Parents sur la maquette smartphone

- Gabarit mobile (`layout_portal.php`) : barre du haut (menu, logo, notifications, initiales du responsable), bandeau « Espace Parents », onglets de l'enfant (Tableau de bord, Suivi & Interventions, Rendez-vous, Documents, puis les autres rubriques selon les droits), menu du bas (Accueil, Suivi, Rendez-vous, Messages, Profil) et panneau Profil (enfants, notifications, WhatsApp, mot de passe, déconnexion). Largeur limitée à un écran de téléphone, centrée sur ordinateur.
- Tableau de bord de l'enfant : sélecteur « Mes enfants », fiche (âge, matricule, inscrit depuis), « Suivis lus » (anneau lus/total), derniers comptes rendus partagés (3), prochain rendez-vous, échange avec l'équipe.
- **Écarts volontaires** : pas de photo (initiales), pas de diagnostic affiché, « Évolution globale 78 % » remplacée par un indicateur réel (suivis lus), pas de « Ajouter un enfant ». Chaque élément reste conditionné aux droits du lien responsable/enfant ; la date de naissance n'est jamais affichée (âge seul).

### Phase 8 quater — Photos du site public

- 12 photos fournies par la direction (libres de droits déclarées), compressées (JPEG progressif, 1100 px) dans `public/assets/img/site/`. Accueil : photo d'en-tête, façade dans « À propos », cartes de services illustrées (CSS, aucun style en ligne), galerie « Vie du centre » (3 photos légendées). Textes alternatifs renseignés.
- Test `SiteTest` : fichiers présents, `alt` renseigné, aucun `style=`. Suite complète : 305 tests, 5791 assertions, OK.
- À confirmer avant mise en ligne : origine et droits à l'image (go-no-go 18 bis), retouche des textes déformés.

### Phase 8 quinquies — Photos sur toutes les pages publiques


- Bandeau commun `resources/views/site/_banner.php` (titre, phrase d'introduction, photo) sur les pages intérieures : présentation, programmes, admission, contact, actualités (liste et détail), antennes, trois formulaires, page « Merci ». Photos et textes d'accessibilité par page dans `_identity.php` (`banners`). Photos recadrées pour retirer les textes déformés. Aucune donnée d'enfant ajoutée.

### Phase 9 — CMS du site public

- Migration `0037_site_cms` : `site_pages` et `site_menu_items` (le menu précédemment codé en dur devient données).
- `SiteCmsService` : création/retrait de pages libres, bibliothèque de photos fixe, menu éditable (rubriques déroulantes à un niveau, ordre, masquage), journalisation complète. `rich_text()` : mise en forme sobre, tout échappé, liens internes seulement.
- Écrans `/site-admin/pages` et `/site-admin/menu`. Publication toujours à quatre yeux (inchangé).
- Tests : `SiteCmsTest` (12 tests). Différé : téléversement d'images, liens externes, sous-rubriques, modèles de page.

### Phase 9 bis — Quatre yeux du site en réglage

Décision de la direction : une seule personne gère le site. Migration `0038_site_self_publish`, réglage `site.four_eyes` (désactivé), tests `SiteTest`/`SiteCmsTest` adaptés. À réactiver ultérieurement.

### Phase 9 ter — Images du site

Migration `0039_site_media`, `SiteMediaService` (ré-encodage JPEG, stockage hors DocumentRoot, confirmation des droits), route publique `/site/media/{uuid}`, écran `/site-admin/media`, image dans le texte (`![description](/site/media/uuid)`), bandeau au choix (bibliothèque ou image téléversée). Tests : `SiteMediaTest`. Différé : recadrage, SVG/GIF, liens externes.

### Phase 9 quater — Bandeau d'accueil fidèle à la maquette

Photo pleine largeur sous un dégradé vert, trait orange sous « plein potentiel », vague orange avec la citation, bouton « Découvrir nos services », en-tête sur une seule ligne. **Écarts volontaires avec la maquette** : pas de pastilles de diaporama (une seule photo), pas d'icônes de réseaux sociaux (aucun compte fourni), menu éditable (CMS) au lieu du menu figé de la maquette, polices système (la maquette est une image).

### Phase 9 quinquies — Accueil : sections rapprochées de la maquette

Bande d'icônes à séparateurs, « À propos » (photo, texte, encadré mission), cartes de services (photo + bandeau vert), chiffres, actualités avec vignette et date (« 21 déc. 2026 »), bandeau orange d'appel à l'action. La galerie « Vie du centre » est supprimée : ses trois photos servent de couvertures d'actualités (migration `0040_site_news_cover`, `site_content.cover_photo` = clé de la bibliothèque ou `media:<uuid>`, choisie à la rédaction d'une actualité). Une image téléversée utilisée comme couverture ne peut pas être retirée.

### Phase 9 sexies — « À propos » et actualités fidèles à la maquette, icônes de réseaux sociaux

« À propos » affiche le premier paragraphe du texte publié (270 caractères au plus, `plain_excerpt()`), le texte complet restant sur la page Présentation ; cartes d'actualités à titre et résumé limités à deux lignes. Icônes Facebook, YouTube, LinkedIn, Instagram dans la barre du haut et le pied de page : sans lien tant que l'adresse n'est pas saisie dans *Site public → Réglages* (`site.social.*`, https uniquement, domaine du réseau vérifié, `target=_blank rel=noopener noreferrer`). Tests : `SiteSocialTest`.

### Phase 9 septies — accueil mobile du site public
Accueil mobile aligné sur la maquette smartphone : bandeau (texte sur fond vert, photo dessous, deux boutons), bandeau d'icônes défilant, « À propos » photo/texte (encadré mission masqué), services en défilement horizontal (balayage), bandeau d'appel vert avec flèche, barre d'onglets fixe (Accueil, Services, Actualités, Admission, Contact — seulement si la page est dans le menu public). Écarts volontaires : pas de loupe de recherche, pas de points/flèches de carrousel, onglets « Départements/Formation AESH » remplacés (pages inexistantes). Suite complète : 331 tests OK.

Bandeau mobile : photo verticale `public/assets/img/site/accompagnement-portrait.jpg` fournie par la direction (droits à confirmer, go-no-go 18 bis), utilisée seulement sur mobile ; boutons côte à côte.

Actualités publiques paginées (9 par page, `?page=N`, page hors limites ramenée à la dernière) : auparavant la liste était plafonnée à 50 sans accès aux plus anciennes.

Dates des écrans du personnel (et du portail) au format français via `fr_day` (date), `fr_dt` (date et heure d’Abidjan) et `fr_hm` (heure) ; les champs de formulaire, les adresses et les exports gardent le format technique.
