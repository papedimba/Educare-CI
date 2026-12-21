# CLAUDE.md — EDUCARE CI

Guide de travail pour Claude Code sur ce dépôt. À lire avant toute modification.

## Projet

Système d'information d'un établissement ivoirien spécialisé dans l'accompagnement d'enfants avec troubles du neurodéveloppement (autisme notamment) : >300 enfants, >50 professionnels, plusieurs antennes. Interface 100 % française (i18n prévue). Mobile-first + PWA.

**Priorités, dans l'ordre : sécurité et confidentialité des enfants > cohérence des données > fiabilité > simplicité d'usage.**

## État actuel

- **Phase 0 (conception) : validée par l'utilisateur.**
- **Phase 1 (socle technique) : implémentée, en attente de revue.** Contenu : noyau MVC (routeur, conteneur, PDO, session, CSRF, vues), migrateur SQL à checksum, authentification (verrouillage, MFA TOTP anti-rejeu + codes de secours, réinitialisation de mot de passe), RBAC + périmètre d'antennes (`Scope`), anti-escalade de privilèges, audit append-only, administration (antennes, utilisateurs, rôles, années, salles, services, groupes), `bin/console`.
- **Phase 2 (enfants) : implémentée, en attente de revue.** Admission, inscriptions, responsables et droits historisés, contacts d'urgence, documents chiffrés, transferts à quatre yeux, matricule. Rôles cliniques sans accès enfants avant la Phase 3 ; consentements en Phase 5.
- **Phase 3 (accompagnement) : validée par l'utilisateur.** Socle clinique : Équipe de suivi, dossier chiffré (visibilité PRIVATE/TEAM/PARENT), supervision journalisée, médical sur motif, bris de glace, PPA versionné, séances avec détection de conflits, présences, `crypto:rotate` (2FA non obligatoire pour le personnel de suivi, décision utilisateur). 
- **Phase 3b : validée.** Modèles d'évaluation versionnés (instantané de grille), emplois du temps + affectation du personnel aux classes, notes (centièmes) et bulletins (validation → publication motivée), rendez-vous, congés et remplacements, `PlanningGuard` partagé, chronologie et échéances de suivi. Différé : notification de bris de glace (SMTP), signature, disponibilités récurrentes, recoupement emploi du temps/séances datées, demandes de RDV des parents (Phase 5).
- **Phase 4a (cœur financier) : validée.** Catalogue/tarifs, payeurs, factures et avoirs, encaissements/affectations/reçus, remboursements à quatre yeux, comptes financiers + grand livre de trésorerie, `PaymentProvider` + provider manuel (jamais de confirmation Mobile Money sans prestataire), comptabilité en partie double (plan **simplifié à valider** par un expert-comptable, écritures immuables par application + triggers, contrepassation, périodes, grand livre, balance, `accounting:verify`). Clôture de période refusée tant que `accounting.referential_validated` ≠ 1.
- **Phase 4b : validée.** Fournisseurs, dépenses (saisie → approbation par un autre → décaissements), transferts entre comptes d'une antenne, clôture de caisse à l'aveugle, rapports financiers + export CSV sécurisé, rapprochement du compte 401 dans `accounting:verify`. **Différé** : RH/paie (4.1), transport/restauration (4.2), états financiers SYSCOHADA et exports comptables, TVA, récurrence, tarification par enfant, webhook, réouverture de période, rapprochement bancaire.
- **Phase 4c : validée.** Contrats du personnel, paie simplifiée (retenues saisies, aucun barème ; préparation → validation par un autre → paiement), abonnements transport/restauration avec brouillons de facture mensuels idempotents, rapprochement 421/431 dans `accounting:verify`. **Différé** : barèmes ITS/CNPS, bulletins PDF, prorata, pointage transport/cantine, cron de facturation, états financiers SYSCOHADA, TVA, webhook, réouverture de période, rapprochement bancaire.
- **Phase 5 (portail parents) : validée.** Invitation/activation (jeton haché à usage unique), accès parent isolé par lien actif + droits par responsable (`PortalAccess`), consultation en lecture seule (présences, RDV, suivis PARENT, bulletins publiés, documents par lien signé, factures/reçus), demandes, messagerie chiffrée par enfant/service, notifications portail + e-mail (file SQL, `notifications:send`), PWA sans cache. **Différé** : paiement en ligne (B4), pièces jointes, RDV direct depuis une demande, SMS/WhatsApp, SMTP de production (requis), filtrage des fils par service.
- **Phase 5b (circuit CESPSY) : validée.** Compte rendu de séance structuré, relecture par un autre habilité (`clinical.review`), réponses/lecture des parents (`portal.followups.reply`), synthèse périodique, tableau de bord `/direction`, notifications (historique, préférence e-mail), rôles `responsable_departement`/`assistant_direction`. Traçabilité : `docs/cahier-des-charges-ecarts.md`. **Différé** : AESH/internat/loisirs/interventions, site public, SMS, notifications séance/réunion/paiement.
- **Phase 6 (exploitation) :** `backup:keygen|run|verify|restore` (chiffrées par clé publique, restauration réellement testée), `maintenance:on|off`, `health:check` étendu, `SecurityAuditTest` (toutes les routes), docs `operations-runbook`, `incident-response`, `security-audit-phase6`, `go-no-go` (**NO-GO données réelles**), `user-guides`, `reversibility-licences-tco`. **Non fait** : déploiement réel, audit externe, SMTP, TCO chiffré.
- **Phase 6 : validée.**
- **Phase 7h (WhatsApp) : validée (compte WhatsApp Business à créer plus tard, canal inactif d'ici là).** Canal supplémentaire des notifications du portail : consentement du responsable prouvé par un code reçu sur le numéro (haché, 10 min, 5 essais), retrait par le portail, par `STOP` (webhook) ou par la direction ; un seul gabarit générique **sans variable** (aucune donnée d'enfant) ; file `whatsapp_messages` traitée par `whatsapp:send` ; `SENT` = accepté par le prestataire, `DELIVERED`/`READ` **uniquement** sur webhook signé HMAC (contraintes SQL) ; plafond 5/jour ; aucun envoi sans configuration `.env` complète ; numéros chiffrés, masqués à l'écran ; transport `CloudApiTransport` (API Cloud de Meta) **jamais appelé en test** (`BlockedWhatsAppTransport` par défaut). Permissions `whatsapp.view|manage`. Différé : messages libres/réponses, compte et gabarits Meta à créer (Q33), SMS.
- **Phase 7g (site public) : validée.** Pages fixes et actualités en texte brut, publiées avec confirmation « aucune donnée d'enfant » (par une autre personne que l'auteur tant que `site.four_eyes` est actif, SQL CHECK ; voir Phase 9) ; site **désactivé par défaut** (`site.enabled`, 404 sinon) ; antennes affichées sur choix (`public_listed`) ; formulaires publics (contact, préinscription, rendez-vous) en **file de modération** chiffrée (aucune écriture dans les dossiers enfants), antispam (champ piège, délai minimal, limite par IP salée, doublons), consentement obligatoire ; `site:purge` (12 mois par défaut) ; permissions `site.edit|publish|requests|manage`. Routes publiques sous `/site`, gestion sous `/site-admin`. Différé : images, accusé de réception e-mail (SMTP), domaine (Q32), SMS.
- **Phase 7f (coaching parental) : validée.** Dossier d'accompagnement par enfant (coach responsable, notes chiffrées, partage motivé aux parents, `portal.coaching.view`), formations parentales avec inscription par le personnel ou le portail (`portal.coaching.register`, autorité parentale), appel ; permissions `coaching.*`. Décisions Q31 : formations gratuites ou payantes (7f bis : brouillon de facture par inscription, catégorie ACTIVITE, grants v19 comptable `coaching.view`), lien de connexion facultatif, pas de visioconférence hébergée ni de liste d'attente ; conservation 5 ans confirmée.
- **Phase 7e (interventions scolaires) : implémentée, en attente de revue.** Établissements partenaires, missions, intervenants affectés (accès limité à ses missions), enfants concernés (facultatif), rapport chiffré relu/validé par un autre (SQL CHECK), permissions `intervention.*` (le préfixe `school.*` appartient aux notes/bulletins). 7e bis : partage motivé aux parents (extrait, `portal.intervention.view`, `intervention.share`) et indicateurs `/direction`. Différé : accès établissements, récurrence, conventions, conservation (Q30).
- **Phase 7d (loisirs) : validée.** Événements par antenne, encadrants (accès limité à ses événements), inscriptions avec capacité, autorisation parentale consignée par la direction (présence refusée sans elle), appel, vue parent `portal.leisure.view`. Décisions Q29 : tarif + brouillon de facture par inscription (ACTIVITE/7066), inscription par les parents depuis le portail (`portal.leisure.register`), pas de liste d'attente ni de signature. Différé : pièces jointes, récurrence, avoir automatique à l'annulation d'un événement facturé.
- **Phase 7c (soutien scolaire) : validée.** Ateliers distincts des classes, intervenants (accès limité à ses ateliers), séances, appel, objectifs individuels chiffrés partagés aux parents sur acte motivé (SQL CHECK), droit parent `portal.support.view`. Décision Q28 : pas de facturation dédiée aux ateliers. Différé : notes/bulletins d'atelier, récurrence.
- **Phase 7b (formation AESH) : validée.** Vagues, candidats/admissions, cours, présences, évaluations, stages/soutenances, résultat proposé puis validé par un autre (SQL CHECK), attestations numérotées/révocables, paiements via brouillons de facture (catégorie `FORMATION`, compte 7068 à valider). Différé : fichiers hébergés, jury, rattrapage, accès AESH aux enfants.
- **Phase 7a (module Internat) + 7a bis : validées.** 7a bis : facturation forfait/jours (catégorie `INTERNAT`, compte 7067 à valider), rapports aux parents rédigés par éducateurs et relus par un autre habilité puis publiés (acte motivé), présence du personnel, planning d'activités. Durée de conservation du suivi quotidien : question ouverte. Admissions, suivi quotidien chiffré (santé restreinte à `boarding.health`, jamais visible des parents), appel du soir, partage motivé, vue parent `portal.boarding.view`, rôle `surveillant_internat`, indicateurs de direction. **Différé** : présence du personnel d'internat, planning d'activités, facturation internat. **Modules restants** : aucun module fonctionnel (SMS non retenu).
- **Phase 8 (habillage CESPSY, 8 bis, 8 ter) : validée.** Charte du logo (vert/orange) appliquée à toute l'application : thème CSS (`public/assets/css/app.css`), menu latéral du personnel regroupé par thème (`resources/views/partials/staff_nav.php`, mêmes droits qu'avant) + barre du haut + menu du bas sur mobile, tableau de bord (accès rapides filtrés par droit, chiffres réels uniquement), connexion en deux colonnes, Espace Parents, site public refait (accueil, en-tête, pied de page). Icônes SVG intégrées (`icon()` dans `app/Helpers/functions.php`), logo `public/assets/img/logo.jpg`, icônes PWA PNG. **Aucune photo d'enfant, aucun diagnostic affiché, aucun chiffre inventé** (les maquettes en contenaient : non repris). Textes provisoires du site (coordonnées, chiffres, services) dans `resources/views/site/_identity.php` : **à remplacer avant d'activer le site**. **Phase 8 bis** : tableau de direction avec graphiques réels (histogramme des séances sur six mois, anneau par spécialité, taux de réalisation, circuit des comptes rendus, finances si `reports.finance`) en SVG calculé côté serveur (`chart_columns`/`chart_donut`, aucune bibliothèque JS, aucun style en ligne, agrégats dans le périmètre d'antennes) ; page enfant de l'Espace Parents (identité à initiales sans photo, prochain rendez-vous parent, suivis non lus, messages, rubriques selon les droits de lien). Tests : `Phase8Test`. **Phase 8 ter** : Espace Parents refait sur la maquette smartphone (barre du haut, bandeau, sélecteur d'enfants, onglets, tableau de bord de l'enfant, menu du bas, menu Profil) ; `/portal` affiche directement le tableau de bord du premier enfant. **Écarts volontaires avec la maquette** : initiales au lieu de photos, pas de diagnostic (« TSA »), « Évolution globale 78 % » remplacé par « Suivis lus » (lus/total, données réelles), pas de « Ajouter un enfant » (le rattachement se fait par l'établissement).
- **Phase 9 (CMS du site public) : implémentée, en attente de revue.** Pages libres créées par la direction (`site_pages`, adresse `/site/pages/{slug}` validée par CHECK, photo de bandeau choisie dans une bibliothèque fixe, aucun téléversement), menu public éditable (`site_menu_items` : pages, destinations système, rubriques déroulantes à un niveau, ordre, masquage), mise en forme sobre du texte (`rich_text()` : intertitres, listes, liens internes `/site/…` uniquement, tout le reste échappé). Droits : créer une page = `site.edit` ; menu et retrait de page = `site.manage` ; **règle des quatre yeux du site : désactivée par décision de la direction (une seule personne gère le site), réglage `site.four_eyes` réactivable dans `/site-admin/settings` ; quand elle est désactivée, l'auteur peut publier son propre texte (confirmation « aucune donnée d'enfant » toujours exigée, `self_published` consigné en base et dans l'audit)**. Une page sans texte publié, ou absente du menu, reste invisible. Migrations `0037_site_cms` et `0038_site_self_publish` (prochaine libre : 0039). Tests : `SiteCmsTest`. Différé : téléversement d'images, liens externes, sous-rubriques, modèles de page.
- **Photos du site public** (Phase 8 quater) : 12 images fournies par la direction dans `public/assets/img/site/` (hero, façade, cartes de services en arrière-plan CSS, galerie « Vie du centre »). Origine et droits à l'image **à confirmer** (go-no-go 18 bis) ; textes déformés sur certaines images. Aucune photo dans le portail ni dans les dossiers.
- **Outil B2** : `tools/hosting-preflight.php` (pré-vérification de l'hébergement, CLI, testé), à exécuter sur le compte Likuid.
- Tests : `vendor/bin/phpunit` (nécessite MariaDB/MySQL, bases `educare_test` et `educare_mig`, voir README). **Ne jamais lancer phpunit dans un shell où l'environnement de dev (`DB_NAME=educare_dev`) est chargé : la suite réinitialiserait cette base.**
- Limites connues de la Phase 1 : voir `docs/development-roadmap.md` §Phase 1.

## Décisions métier VALIDÉES (ne pas simplifier, ne pas redemander)

1. **SINGLE_MULTI** : un établissement principal, N antennes, direction centrale, transferts d'enfants avec historique, droits par antenne.
2. **Gestion financière intégrée** : facturation → encaissement/décaissement → comptabilisation (trois couches strictement séparées), comptabilité en partie double, SYSCOHADA révisé (règles exactes à valider, voir open-questions).
3. **Portail parents complet**, avec droits par responsable légal et règle de visibilité sur chaque information.

## Contraintes techniques (hébergement mutualisé cPanel / Likuid)

- PHP **8.2 minimum** (code compatible 8.2, cible 8.4). Ne pas utiliser de fonctionnalité PHP ≥ 8.3 (ex. typed class constants, `json_validate`, `#[\Override]`).
- MySQL/MariaDB, InnoDB, utf8mb4. PDO uniquement, requêtes préparées uniquement.
- Interdits : Docker en prod, Redis, Node permanent, workers permanents, microservices, root.
- Tâches planifiées = **cron cPanel** appelant `php bin/console …`. Files d'attente = table SQL traitée par cron.
- Code, config, storage, sauvegardes **hors DocumentRoot** ; seul `public/` est exposé.
- Dépendances Composer minimales, versions vérifiées sur Packagist avant ajout.
- Pas de build front obligatoire : Bootstrap 5, JS natif, Chart.js servis en fichiers statiques versionnés.

## Règles absolues

- **Aucune donnée réelle d'enfant** dans le dépôt, les tests, les fixtures, ni sur l'hébergement tant que la validation juridique (hébergement Canada, loi 2013-450, ARTCI) n'est pas obtenue. Données fictives uniquement.
- Jamais de secret, `.env`, clé de chiffrement ou sauvegarde dans Git.
- Contrôle d'accès **côté serveur** à chaque requête (permission + périmètre antenne + lien avec l'enfant). Jamais seulement dans l'UI.
- Notes privées, évaluations confidentielles, observations internes, données médicales : **jamais visibles des parents par défaut**. Partage = acte explicite, journalisé, avec règle de visibilité.
- Écritures comptables validées : **immuables** (contrepassation uniquement). Débit = crédit toujours.
- Aucune transaction Mobile Money « simulée » présentée comme confirmée. Statut `CONFIRMED` uniquement après confirmation du prestataire (webhook/API vérifié).
- Aucun diagnostic automatique.
- Ne jamais déclarer un test/commande/migration exécuté sans l'avoir réellement exécuté.

## Conventions

- Montants : entiers en **unité mineure de la devise** (XOF = 1, pas de décimales), type `BIGINT`. Jamais de float.
- Dates en UTC en base, affichage `Africa/Abidjan`.
- Identifiants publics exposés aux URL : UUID v4 (pas d'ID auto-incrémentés dans les URL).
- Suppressions : logiques (`deleted_at`) pour données métier ; jamais de DELETE sur finance/compta/audit.
- Namespaces PSR-4 `App\`. Un module = un sous-dossier dans chaque couche (`Controllers/Children/…`).
- Contrôleurs fins ; logique dans `Services/` ; SQL dans `Repositories/`.
- Migrations SQL versionnées dans `database/migrations/NNNN_description.sql`, jamais modifiées après fusion.
- Commits en français ou anglais, explicites, un sujet par commit.

## Git

- Ne pas travailler sur `main`. Branches : `feature/*`, `fix/*`, `security/*`, `refactor/*`, `docs/*`.
- Branche de travail imposée par l'environnement de cette session : `claude/happy-franklin-8vg9r1` (équivalent de `docs/phase-0-project-foundation` pour la Phase 0).
- Pas de Pull Request sans demande explicite.

## Documentation à maintenir

`README.md`, `docs/functional-specifications.md`, `docs/technical-architecture.md`, `docs/database-design.md`, `docs/permissions-matrix.md`, `docs/security-policy.md`, `docs/deployment-guide.md`, `docs/development-roadmap.md`, `docs/open-questions.md`.

## Rapport de fin de phase

Format imposé (section 18 du prompt maître) : objectifs, fonctionnalités, fichiers créés/modifiés, tables, tests réellement exécutés, risques, problèmes non résolus, décisions attendues, branche, commit, prochaine étape.
