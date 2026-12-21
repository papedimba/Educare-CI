# Matrice des rôles et permissions — EDUCARE CI

Version 0.1 (Phase 0) — **proposition à valider par la direction**. Les rôles sont configurables : cette matrice décrit les rôles système initiaux (seed).

## 1. Modèle

Permission = `module.ressource.action`. Actions : `view`, `create`, `update`, `delete` (logique, là où autorisé), `validate`, `export`, `print`, `share`, `sensitive` (données sensibles).

Un accès effectif exige : **permission** ∩ **antenne autorisée** ∩ **lien avec l'enfant** (pour les données d'un enfant) ∩ **visibilité de l'enregistrement**. Voir `technical-architecture.md` §4.

Légende des cellules : **V** voir · **C** créer · **M** modifier · **S** supprimer · **A** valider · **X** exporter · **I** imprimer · **P** partager · **D** données sensibles · `—` aucun accès · `(eq)` limité aux enfants de son équipe de prise en charge · `(own)` limité à ses propres enregistrements.

## 2. Périmètre par rôle

| Rôle | Antennes | Accès enfant |
|---|---|---|
| Super administrateur | Toutes | Aucun contenu clinique par défaut (technique/compte) |
| Directeur général | Toutes | Administratif + clinique en lecture avec journalisation renforcée |
| Directeur d'antenne | Les siennes | Idem sur son périmètre |
| Administrateur | Selon attribution | Administratif |
| Secrétaire | Selon attribution | Administratif |
| Responsable pédagogique | Selon attribution | Scolaire + PPA/bilans communicables |
| Enseignant | Selon attribution | Ses classes/groupes |
| Éducateur spécialisé | Selon attribution | Équipe de prise en charge |
| Psychologue / Orthophoniste / Psychomotricien / Ergothérapeute / Kinésithérapeute | Selon attribution | Équipe de prise en charge (eq) |
| Personnel infirmier | Selon attribution | Équipe + données médicales |
| Comptable / Caissier | Selon attribution | Finance uniquement, aucun clinique |
| Responsable transport / restauration | Selon attribution | Listes minimales (sans clinique) |
| Parent / Responsable légal | Ses enfants | Selon `guardian_permissions` |

## 3. Matrice par module

Colonnes : **Adm** administration · **Enf** enfants (administratif) · **Cli** dossier clinique (évaluations, PPA, bilans) · **Med** données médicales · **Cpt** comportement/thérapies · **Sco** scolaire/présences · **Pla** planning/RDV · **Fac** facturation · **Cai** caisse/encaissements · **Tré** trésorerie/dépenses · **Cpa** comptabilité · **Per** personnel · **T&R** transport/restauration · **Com** communication · **Rap** rapports.

| Rôle | Adm | Enf | Cli | Med | Cpt | Sco | Pla | Fac | Cai | Tré | Cpa | Per | T&R | Com | Rap |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Super administrateur | V C M | — | — | — | — | — | — | — | — | — | — | — | — | V | V (technique) |
| Directeur général | V M | V X I | V X (journalisé) | V D (motif) | V (journalisé) | V X | V | V A X | V | V A | V A X | V C M A | V | V C P | V X I |
| Directeur d'antenne | V M (périm.) | V C M A X I | V (périm., journalisé) | — | V (périm.) | V C M | V C M | V A | V | V | V | V (périm.) | V C M | V C P | V X I |
| Administrateur | V C M | V C M X I | — | — | — | V C M | V C M | V C M | V | — | — | V C M | V C M | V C | V X |
| Secrétaire | — | V C M I | — | — | — | V C M | V C M | V C | V C | — | — | — | V | V C | V |
| Responsable pédagogique | — | V | V C M A P | — | V | V C M A | V C M | — | — | — | — | V (eq) | — | V C | V X |
| Enseignant | — | V (eq) | V (partagé équipe) | — | V C (own) | V C M (classes) | V | — | — | — | — | — | — | V C | V (classes) |
| Éducateur spécialisé | — | V (eq) | V C M (eq) | — | V C M (eq) | V | V C | — | — | — | — | — | — | V C | V (eq) |
| Psychologue | — | V (eq) | V C M A P D (eq) | V (eq, motif) | V C M A (eq) | V | V C M | — | — | — | — | — | — | V C | V (eq) X |
| Orthophoniste | — | V (eq) | V C M A P (eq) | — | V C M A (eq) | V | V C M | — | — | — | — | — | — | V C | V (eq) |
| Psychomotricien | — | V (eq) | V C M A P (eq) | — | V C M A (eq) | V | V C M | — | — | — | — | — | — | V C | V (eq) |
| Ergothérapeute | — | V (eq) | V C M A P (eq) | — | V C M A (eq) | V | V C M | — | — | — | — | — | — | V C | V (eq) |
| Kinésithérapeute | — | V (eq) | V C M A P (eq) | — | V C M A (eq) | V | V C M | — | — | — | — | — | — | V C | V (eq) |
| Personnel infirmier | — | V (eq) | V (eq) | V C M D (eq) | V (eq) | V | V C | — | — | — | — | — | V (régimes) | V C | V (eq) |
| Comptable | — | V (identité, payeur) | — | — | — | — | — | V C M A X | V X | V C M A X | V C M A X | — | — | — | V X (finance) |
| Caissier | — | V (identité, payeur) | — | — | — | — | — | V | V C I | V (sa caisse) | — | — | — | — | V (sa caisse) |
| Responsable transport | — | V (liste, adresse, arrêt) | — | — | — | V (présences) | V | V (abonnements) | — | V (dépenses transport) | — | V (chauffeurs) | V C M A | V C | V |
| Responsable restauration | — | V (liste) | — | — | — | V (présences repas) | V | V (abonnements) | — | V (dépenses repas) | — | — | V C M A | V C | V |
| Parent | — | via droits | — | — | — | via droits | via droits | via droits | — | — | — | — | — | V C | — |
| Responsable légal | — | via droits | — | — | — | via droits | via droits | via droits | — | — | — | — | — | V C | — |

Notes :
- « Parent » et « Responsable légal » sont des rôles du portail ; les droits réels se règlent par enfant dans `guardian_permissions` (le responsable légal avec autorité parentale reçoit un jeu par défaut plus large, modifiable).
- Aucune ligne n'accorde `*.sensitive` par défaut en dehors de : psychologue (clinique), infirmier (médical), directeur général (avec motif).
- Le super administrateur gère comptes et configuration technique mais **n'a pas** de lecture clinique ; en cas de besoin il doit s'attribuer un rôle, ce qui est journalisé et notifié.
- Principe des quatre yeux : validation de remboursement > seuil, réouverture de période comptable, suppression d'enfant → deux acteurs distincts.

## 4. Droits des responsables légaux (par enfant)

| Code | Description | Défaut autorité parentale | Défaut autre responsable |
|---|---|---|---|
| `portal.attendance.view` | Présences/absences | ✔ | ✔ |
| `portal.appointments.view` / `.request` | RDV | ✔ | ✔ voir, ✘ demander |
| `portal.followups.view` | Suivis marqués `GUARDIAN_SHARED` | ✔ | ✘ |
| `portal.documents.view` | Documents partagés | ✔ | ✘ |
| `portal.invoices.view` | Factures | ✔ si responsable financier | ✘ |
| `portal.payments.make` | Payer en ligne | ✔ si responsable financier | ✘ |
| `portal.messages.use` | Messagerie | ✔ | ✔ |
| `portal.notifications.receive` | Notifications | ✔ | ✔ |
| `portal.requests.create` | Demandes administratives | ✔ | ✘ |

Ces défauts sont des **propositions**. Toute restriction (ex. séparation de parents, décision judiciaire) est enregistrée avec justificatif, début/fin et auteur.

## 5. Tests de permissions à écrire (Phase 1+)

Pour chaque rôle × module : accès autorisé, refusé, hors antenne, hors équipe, modification d'identifiant dans l'URL, donnée `PRIVATE_AUTHOR` d'un collègue, parent d'un autre enfant, responsable restreint, export hors périmètre.

## 8. Implémentation Phase 3

Principe : **permission + périmètre d'antenne + (équipe de prise en charge | supervision | accès exceptionnel actif)**. Hors de ces cas, un dossier est indiscernable d'un dossier inexistant (404) ; seul un détenteur de `clinical.breakglass` voit le matricule et le formulaire d'accès exceptionnel (403).
- **Types d'écrits lisibles** : `clinical.view` → observations et événements ABC ; `clinical.assess` → + évaluations, bilans, comptes rendus de séance ; `clinical.medical.view` → médical, uniquement sur motif (journalisé). Supervision (DG, directeur d'antenne) : tous types sauf médical (DG seulement, avec motif), **jamais** les notes privées ni les brouillons des autres.
- **Écriture** : réservée aux membres de l'équipe, jamais en supervision ni en accès exceptionnel. Seul l'auteur modifie son brouillon, le valide, y ajoute un addendum, ou le partage aux parents.
- **Rôles** : thérapeutes (ortho, psychomot., ergo, kiné) et psychologue : suivi complet + PPA (création et validation) ; éducateur spécialisé : suivi complet + PPA (création) ; enseignant : observations/ABC + appel ; infirmier : médical ; responsable pédagogique : suivi + gestion d'équipe + planning ; directeur d'antenne : supervision + gestion d'équipe + relecture des accès exceptionnels ; secrétariat/administrateur : planning et appel **sans** aucun accès clinique ; finance, transport, restauration : aucun accès clinique.
- **2FA** : non obligatoire pour le personnel de suivi (décision de l'utilisateur) ; elle reste obligatoire pour les rôles de la Phase 1 (super admin, DG, directeur d'antenne, psychologue, infirmier, comptable, caissier) et activable volontairement par tout compte. Migration `0011`.
- **Conséquence sur l'anti-escalade** : le rôle DG porte désormais des permissions (données médicales) que le directeur d'antenne n'a pas ; un directeur d'antenne ne peut donc plus créer de compte DG (la mise en garde Phase 1 est levée).

## 7. Implémentation Phase 2

Nouvelles permissions : `children.view|create|update|admit`, `children.transfer.request|approve`, `children.guardians.view|update`, `children.documents.view|create|delete`.
- Secrétaire : vue, création, modification, responsables, documents (création/lecture) ; pas d'admission, de transfert ni de suppression de document.
- Directeur d'antenne : tout ce qui précède + admission, suppression de document, demande **et** approbation de transfert (jamais sur sa propre demande).
- Administrateur : comme la secrétaire + demande de transfert. Responsable pédagogique : lecture seule de la liste/fiche. Directeur général : lecture, responsables, documents, approbation de transfert (aucune écriture).
- **Rôles cliniques, éducatifs, infirmiers, restauration, transport, finance : aucun accès aux enfants** jusqu'à la Phase 3.
- Un identifiant hors périmètre ou lié à un autre enfant répond 404 ; une permission manquante répond 403 avant la résolution de l'objet.
- Les droits Phase 2 sont appliqués **une seule fois par base** (marqueur `seed.grants_version`) : un retrait manuel par un administrateur n'est pas annulé par un re-seed. `super_admin` est toujours resynchronisé.

## 6. Implémentation Phase 1

Seules les permissions du socle existent (`dashboard.view`, `admin.antennes.*`, `admin.users.*`, `admin.roles.*`, `admin.reference.*`, `audit.logs.view`) ; les permissions des modules métier seront ajoutées avec chaque phase. Rôles système créés : les 20 de la section 2 (rôles Parent/Responsable légal de type `GUARDIAN`, sans permission avant la Phase 5). Rôles exigeant la 2FA : super administrateur, directeur général, directeur d'antenne, psychologue, personnel infirmier, comptable, caissier.

Règles de gouvernance appliquées et testées :
- Un utilisateur ne peut attribuer un rôle que si **toutes** ses permissions lui appartiennent aussi (pas d'escalade), et uniquement sur des antennes de son périmètre.
- Un utilisateur ne peut pas gérer un compte dont les permissions dépassent les siennes, ni modifier ses propres rôles/antennes ni se désactiver.
- Le rôle `super_admin` n'est pas modifiable ; modifier les permissions d'un rôle exige de détenir soi-même les permissions concernées.
- Créer une antenne et gérer les années scolaires exigent un périmètre global.
- Conséquence à connaître : tant que les permissions du rôle « Directeur général » sont un sous-ensemble de celles du « Directeur d'antenne » (c'est le cas en Phase 1), un directeur d'antenne peut créer un compte DG **limité à son antenne**. Cela ne donne aucun droit supplémentaire ; la règle se resserrera d'elle-même quand le DG gagnera des permissions propres.

## 9. Implémentation Phase 3b (grants version 4)

Nouvelles permissions : `assessment.templates.manage`, `timetable.view|manage`, `school.view|read_all|grade|grade_all|report.validate|report.publish`, `appointments.view|manage`, `leaves.request|manage`.
- **Notes et bulletins** : l'enseignant saisit et lit les notes **de ses classes** (`school.grade`, classes affectées) ; la lecture/saisie de toute classe du périmètre est réservée au responsable pédagogique et au directeur d'antenne (DG : lecture seule). Valider un bulletin : responsable pédagogique, directeur d'antenne ; **publier aux parents** : mêmes rôles, motif obligatoire, journalisé. **Secrétariat, administrateur, finance, thérapeutes : aucun accès aux notes.** Classe non affectée ou autre antenne : 404.
- **Emplois du temps / affectation du personnel** : consultation pour les enseignants et éducateurs (leurs classes), gestion pour direction d'antenne, administrateur, secrétaire, responsable pédagogique.
- **Modèles d'évaluation** : psychologue et responsable pédagogique ; tout membre pouvant rédiger une évaluation utilise les modèles actifs.
- **Rendez-vous** : voir les siens (`appointments.view`, tout le personnel métier), planifier/annuler dans le périmètre (`appointments.manage` : direction, administrateur, secrétaire, responsable pédagogique). La note d'un rendez-vous n'est lisible que de l'organisateur et des participants.
- **Congés** : tout le personnel demande (`leaves.request`) ; décision et remplacements : direction d'antenne, administrateur, responsable pédagogique, **jamais sur sa propre demande**, uniquement pour le personnel du périmètre.
- Les droits sont appliqués une seule fois par base (marqueur `seed.grants_version`), sans écraser un retrait manuel. Test : `SeederUpgradeTest::testPhase3bGrantsLeastPrivilege`.

## 15. Implémentation Phase 7a (grants version 10) — internat

Droits : `boarding.view` (voir l'internat de son périmètre, hors santé), `boarding.manage` (admettre/clôturer), `boarding.log` (saisie quotidienne, appel du soir), `boarding.health` (lire/saisir la santé, lecture journalisée), `boarding.share` (partager/retirer aux parents, motif obligatoire). Côté parent : `portal.boarding.view` par responsable (défaut = autorité parentale).
Attribution : `directeur_antenne` → view, manage, log, share (**pas** health) ; `directeur_general` et `responsable_departement` → view ; nouveau rôle `surveillant_internat` → dashboard, view, log, rendez-vous, congés ; `infirmier` → view, log, health. `administrateur`, `secretaire` : aucun droit internat (testé). Toutes les routes sont en plus bornées par le périmètre d'antenne.

**Phase 7a bis (grants version 11).** Nouveaux droits : `boarding.report` (rédiger un rapport pour les familles), `boarding.review` (relire, valider/renvoyer, publier/retirer — **jamais sur son propre rapport**), `boarding.staff` (planning et pointage du personnel d'internat). Attribution : `educateur_specialise` → view, log, report ; `directeur_antenne` → review, staff (en plus de l'existant) ; `directeur_general`, `responsable_departement` → review ; `responsable_pedagogique` → view, review. Facturation de l'internat : droit `billing.manage` existant (le comptable n'a pas besoin de `boarding.view`). Activités : lecture `boarding.view`, écriture `boarding.manage`. Un brouillon n'est visible que de son auteur ; les relecteurs ne voient que les rapports soumis ou validés de leur périmètre.

## 14. Implémentation Phase 5b (grants version 9)

Nouveaux droits : `clinical.review` (relire/valider ou renvoyer un compte rendu soumis ; jamais le sien), `dashboard.direction` (tableau de bord `/direction`). Attribution : `directeur_general`, `directeur_antenne` → les deux ; `responsable_departement` (nouveau) → `dashboard.view`, `clinical.review`, `clinical.supervise`, `sessions.view`, `attendance.view`, `dashboard.direction`, `appointments.view`, `leaves.request` ; `assistant_direction` (nouveau) → `dashboard.view`, `appointments.view`, `leaves.request` seulement. `administrateur` n'a aucun droit clinique ni de relecture (testé). Côté parent : droit par responsable `portal.followups.reply` (défaut = autorité parentale).

## 13. Implémentation Phase 5 (grants version 8) — portail parents

Deux niveaux : (1) permissions **personnel** `portal.invite`, `portal.requests.handle`, `portal.messages.staff` ; (2) droits **par responsable et par enfant** (`guardian_permissions`, §4) appliqués côté serveur par `PortalAccess::link()` (lien actif obligatoire → 404 sinon ; droit manquant → 403).
| Rôle | Droits personnel |
|---|---|
| secretaire, directeur_general, directeur_antenne | `portal.invite`, `portal.requests.handle`, `portal.messages.staff` |
| responsable_pedagogique | `portal.requests.handle`, `portal.messages.staff` |
Les rôles cliniques n'ont aucun accès par défaut. Le périmètre d'antenne de l'enfant s'applique aux demandes et à la messagerie. Les comptes `GUARDIAN` n'ont **aucune** permission RBAC : ils n'atteignent que `/portal/*` (middleware `portal`), le personnel n'y entre pas (403).
Correspondance droits parent → données : `attendance.view` (présences), `appointments.view` (RDV de type réunion parents/bilan uniquement), `followups.view` (écrits à visibilité PARENT, validés, non médicaux), `documents.view` (documents `GUARDIAN_SHARED` + bulletins publiés), `invoices.view` (factures émises dont le payeur est ce responsable, pour cet enfant, et reçus), `messages.use`, `requests.create` / `appointments.request` (demandes), `notifications.receive`. `payments.make` : stocké mais **sans effet** (paiement en ligne différé, B4).
Tests : `PortalTest` (16 tests).

## 12. Implémentation Phase 4c (grants version 7)

Nouvelles permissions : `hr.view|manage`, `payroll.prepare|validate|pay`, `subscriptions.view|transport|catering`.
| Rôle | Droits |
|---|---|
| directeur_general, directeur_antenne | `hr.view`, `hr.manage`, `payroll.validate`, `subscriptions.view` |
| comptable | `hr.view`, `payroll.prepare`, `payroll.pay`, `subscriptions.view/transport/catering` — **ni gestion des contrats ni validation** |
| responsable_transport / responsable_restauration | `subscriptions.view` + leur seule catégorie |
Tests : `HrOperationsTest::testAccessAndWeb`.

## 11. Implémentation Phase 4b (grants version 6)

Nouvelles permissions : `suppliers.manage`, `expenses.view|create|approve|pay`, `treasury.transfer`, `cash.close`, `reports.finance`.
| Rôle | Droits |
|---|---|
| comptable | `suppliers.manage`, `expenses.view/create/pay`, `treasury.transfer`, `reports.finance` — **pas d'approbation** |
| caissier | `cash.close` seulement |
| directeur_antenne, directeur_general | `expenses.view`, `expenses.approve`, `reports.finance` — **ni saisie ni décaissement** |
Tests : `ExpensesTest::testAccessAndWeb`.

## 10. Implémentation Phase 4a (grants version 5)

Nouvelles permissions : `billing.view|manage|credit`, `catalog.manage`, `payments.view|receive|refund.request|refund.approve`, `treasury.manage`, `acct.view|post_manual|reverse|manage|close`.
| Rôle | Droits financiers |
|---|---|
| comptable | `billing.view/manage/credit`, `catalog.manage`, `payments.view/receive/refund.request`, `treasury.manage`, `acct.view/post_manual/reverse/manage` — **ni clôture, ni approbation de remboursement** |
| caissier | `billing.view`, `payments.view`, `payments.receive` |
| directeur_antenne | `billing.view`, `payments.view`, `payments.refund.approve`, `acct.view` |
| directeur_general | idem + `acct.close` |
| administrateur | `billing.view` |
| secrétaire, rôles cliniques et scolaires | aucun |
`super_admin` reçoit tout. Les rôles financiers n'ont pas `children.view`. Test : `FinanceTest::testLeastPrivilegeGrants`, `SeederUpgradeTest`.

## 16. Implémentation Phase 7b (grants version 12) — formation AESH
Droits : `aesh.view` (lecture de son périmètre), `aesh.manage` (vagues, candidats, admissions, cours, séances, stages, supports), `aesh.teach` (formateur : appel, évaluations, notes, suivi de stage), `aesh.validate` (valider les résultats, délivrer et révoquer les attestations). Attribution : `directeur_antenne` → view, manage, validate ; `directeur_general` → view, validate ; `responsable_pedagogique` → view, manage, teach ; `secretaire` → view, manage ; `comptable` → view (lecture seule, pour facturer : il garde `billing.manage`) ; nouveau rôle `formateur_aesh` → dashboard.view, view, teach, leaves.request. **Quatre yeux** : le résultat d'un apprenant est calculé/proposé par une personne (`aesh.teach` ou `aesh.manage`) et validé par une AUTRE (`aesh.validate`), en service et par contrainte SQL. Facturation d'un apprenant : `billing.manage` + `aesh.view`.

## 17. Implémentation Phase 7c (grants version 13) — soutien scolaire
Droits : `support.view` (ateliers où l'on intervient), `support.manage` (tous les ateliers du périmètre : création, clôture, intervenants, enfants), `support.teach` (séances, appel, objectifs, dans ses ateliers), `support.share` (partager/retirer un objectif aux parents, motivé). Attribution : `directeur_antenne` → view, manage, share ; `directeur_general` → view ; `responsable_pedagogique` → view, manage, teach, share ; `enseignant` → view, teach. Sans `support.manage`, un enseignant ne voit que les ateliers où il est intervenant (404 sinon). Droit parent `portal.support.view` (autorité parentale par défaut, rattrapé par la migration).

## 18. Implémentation Phase 7d (grants version 14) — loisirs
Droits : `leisure.view` (événements où l'on est encadrant), `leisure.manage` (tous les événements du périmètre : création, annulation, encadrants, inscriptions, **consignation de l'autorisation parentale**), `leisure.animate` (appel de ses événements). Attribution : `directeur_antenne` et `responsable_pedagogique` → view, manage, animate ; `directeur_general` → view ; `educateur_specialise` et `enseignant` → view, animate. Sans `leisure.manage`, on ne voit que les événements où l'on est encadrant (404 sinon). L'encadrant ne consigne pas l'autorisation. `comptable` → `leisure.view` en lecture seule (grants v15) : il voit les événements de son périmètre et, avec `billing.manage`, crée le **brouillon de facture** d'une inscription (catégorie Activité). Droits parents : `portal.leisure.view` et `portal.leisure.register` (inscrire/annuler soi-même ; vaut autorisation parentale ; autorité parentale requise)  (autorité parentale par défaut, rattrapés par les migrations) : le parent ne voit que les événements où son enfant est inscrit.

## 19. Implémentation Phase 7e (grants version 16) — interventions scolaires
Droits : `intervention.view` (missions où l'on est intervenant), `intervention.manage` (établissements partenaires, missions, intervenants, enfants concernés, annulation), `intervention.report` (intervenant affecté : clôturer la mission, rédiger et soumettre le rapport), `intervention.validate` (relire, valider ou renvoyer un rapport — **jamais le sien**). Attribution : `directeur_antenne` → view, manage, validate ; `directeur_general` → view ; `responsable_pedagogique` → view, manage, report, validate ; `responsable_departement` → view, report, validate ; `educateur_specialise`, `enseignant`, `psychologue`, `orthophoniste` → view, report. Sans manage ni validate, on ne voit que ses missions (404 sinon). Un gestionnaire non affecté ne peut ni clôturer ni rédiger. Un brouillon de rapport n'est visible que de son auteur (y compris son statut dans la liste). Aucun accès parent (Q30).

**7e bis (grants version 17)** : `intervention.share` (directeur_antenne, responsable_pedagogique) — partager ou retirer aux parents un rapport **validé** (motif obligatoire, journalisé). Droit parent `portal.intervention.view` (autorité parentale par défaut, rattrapé par la migration 0032) : le parent ne voit que l'extrait (déroulement et suites à donner) des rapports partagés des missions qui concernent son enfant ; les observations ne sortent jamais. Aucun accès pour les établissements partenaires (décision Q30 : document de restitution remis par la direction).

## 20. Implémentation Phase 7f (grants version 18) — coaching parental

Droits : `coaching.view` (ses accompagnements et formations ; la gestion voit tout le périmètre), `coaching.manage` (ouvrir/clore un accompagnement, changer le coach, créer/annuler des formations, inscrire des responsables), `coaching.coach` (écrire les notes — **uniquement le coach responsable du dossier** —, animer une formation), `coaching.share` (partager ou retirer une note aux parents, motif obligatoire). Attribution : directeur_general (view) ; directeur_antenne (view, manage, share) ; responsable_pedagogique (view, manage, coach, share) ; responsable_departement, psychologue, educateur_specialise (view, coach). Le comptable n'a aucun accès. Droits parent : `portal.coaching.view` (notes partagées) et `portal.coaching.register` (inscription aux formations de l'antenne, **autorité parentale requise**) ; ils sont rattrapés par la migration 0033 pour les liens actifs avec autorité parentale. Un dossier hors périmètre ou confié à un autre coach répond 404.

**7f bis (grants version 19, décisions Q31)** : `coaching.view` pour le comptable (formations parentales du périmètre uniquement, lecture seule ; aucun dossier de famille) afin de facturer les inscriptions avec `billing.manage`. Les formations payantes produisent un **brouillon** de facture par inscription (catégorie Activité, compte 7066 à valider), jamais émis automatiquement ; une inscription facturée ne s'annule plus en ligne ni par le personnel (avoir préalable), et une formation avec inscriptions facturées ne s'annule pas.

## 21. Implémentation Phase 7g (grants version 20) — site public

Droits : `site.edit` (rédiger des brouillons ; **modifier seulement ses propres brouillons**), `site.publish` (publier ou retirer ; **jamais son propre contenu**, contrainte SQL), `site.requests` (traiter les demandes reçues, **dans son périmètre d'antennes**, consultation journalisée), `site.manage` (activer le site, antennes affichées, conservation). Attribution : directeur_general (tous) ; directeur_antenne et assistant_direction (edit, requests). Les pages `/site/*` sont publiques mais répondent 404 tant que le site n'est pas activé ; elles n'affichent que du texte publié, jamais de donnée d'enfant ni de compte.

**Phase 9 (CMS)** : créer/modifier la fiche d'une page libre = `site.edit` ; ajouter la page au menu à la création, éditer/ordonner/supprimer les entrées du menu et retirer une page (seulement si aucune version publiée) = `site.manage`. Les pages du socle ne se retirent pas. Un retrait de menu ne supprime jamais une page. Tout est journalisé (`site.page_*`, `site.menu_item_*`).

## 22. Implémentation Phase 7h (grants version 21) — WhatsApp

Droits : `whatsapp.view` (compteurs, échecs, consentements avec numéro masqué ; aucun contenu de message) pour directeur_general et assistant_direction ; `whatsapp.manage` (retirer un consentement sur demande) pour directeur_general. Côté parent : choix personnel au niveau du **responsable** (`/portal/whatsapp`), indépendant des droits par enfant ; aucun droit par enfant n'est nécessaire car le message ne contient rien sur l'enfant. Le webhook `/webhooks/whatsapp` est public mais authentifié : secret de vérification (GET) et signature HMAC-SHA256 du corps (POST) ; non configuré = 404.

**Phase 9 bis** : `site.publish` ne s'applique à son propre texte que si le réglage `site.four_eyes` est désactivé (état actuel). Réactivation par `site.manage` dans `/site-admin/settings` ; les contenus déjà publiés restent valides.

**Phase 9 ter (images)** : téléverser et choisir une image = `site.edit` ; retirer = `site.manage` ; aperçu dans l'administration = tout droit `site.*` ; diffusion publique `/site/media/{uuid}` anonyme mais soumise au réglage `site.enabled`.
