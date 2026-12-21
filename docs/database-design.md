# Modèle de données — EDUCARE CI

Version 0.1 (Phase 0) — conception conceptuelle/logique, **aucune migration encore écrite ni exécutée**.

## 1. Conventions

- Moteur InnoDB, `utf8mb4_unicode_ci`.
- PK : `id BIGINT UNSIGNED AUTO_INCREMENT` (interne). Tables exposées en URL : colonne `uuid CHAR(36) UNIQUE`.
- Colonnes communes : `created_at`, `updated_at` (UTC), `created_by`, `updated_by` (FK `users`), et `deleted_at` pour suppression logique des tables métier non financières.
- Montants : `BIGINT` unité mineure ; colonne `currency CHAR(3) DEFAULT 'XOF'`.
- Énumérations : `VARCHAR` + contrainte `CHECK` (MariaDB ≥10.2 / MySQL ≥8.0.16) ou table de référence ; pas de `ENUM` natif (migrations difficiles).
- FK `ON DELETE RESTRICT` par défaut (rien ne se supprime en cascade silencieusement) ; `CASCADE` uniquement pour tables de liaison pures.
- Champs chiffrés applicatifs marqués 🔒 (stockés `VARBINARY`/`TEXT` avec en-tête de version de clé).
- Index : toute FK, tout `antenne_id`, toute colonne de filtre fréquent ; index composites `(antenne_id, statut, date)` pour listes.
- Migrations : `database/migrations/NNNN_*.sql`, table `schema_migrations(version, checksum, applied_at)`.

## 2. Domaines et tables

### 2.1 Organisation et accès (migration 0001–0003)
| Table | Colonnes clés | Notes |
|---|---|---|
| `establishments` | id, name, legal_name, registration_no, country, currency, timezone | 1 ligne (établissement principal) |
| `antennes` | id, establishment_id, code UNIQUE, name, address, phone, is_active, is_headquarters | |
| `users` | id, uuid, email UNIQUE, password_hash, user_type (`STAFF`,`GUARDIAN`), status, last_login_at, must_change_password, mfa_enabled, 🔒mfa_secret, locked_until | |
| `roles` | id, code UNIQUE, label, is_system, user_type | rôles configurables |
| `permissions` | id, code UNIQUE (`module.ressource.action`), label, is_sensitive | seedé |
| `role_permissions` | role_id, permission_id | PK composite |
| `user_roles` | user_id, role_id, valid_from, valid_to | historisé |
| `user_antennes` | user_id, antenne_id (NULL = toutes), valid_from, valid_to | périmètre |
| `login_attempts` | id, email_hash, ip, success, created_at | rate-limit |
| `password_resets`, `mfa_backup_codes`, `trusted_devices` | | jetons hachés |
| `settings` | key, value, antenne_id NULL | |
| `school_years` | id, label, start_date, end_date, is_current | |
| `rooms` | id, antenne_id, name, capacity | |
| `services` | id, antenne_id, name | |
| `classes_groups` | id, antenne_id, school_year_id, name, kind (`CLASSE`,`GROUPE`), service_id, capacity | |

### 2.2 Enfants et responsables (0004–0006)
| Table | Colonnes clés | Notes |
|---|---|---|
| `children` | id, uuid, matricule UNIQUE, last_name, first_name, birth_date, sex, birth_place, nationality, photo_document_id, current_antenne_id, status (`PREINSCRIT`,`ADMIS`,`INSCRIT`,`SORTI`,`ARCHIVE`…), languages | identité administrative |
| `child_admissions` | id, child_id, status, decided_by, decided_at, reason | historique de décisions |
| `enrollments` | id, child_id, school_year_id, antenne_id, class_group_id, start_date, end_date, status | historique d'inscriptions ; UNIQUE (child, school_year) actif |
| `child_antenne_history` | id, child_id, from_antenne_id, to_antenne_id, effective_date, reason, requested_by, approved_by | transferts |
| `guardians` | id, uuid, user_id NULL, last_name, first_name, phone, email, address, id_document_no 🔒 | |
| `child_guardians` | id, child_id, guardian_id, relationship, has_parental_authority, is_primary, is_financial_responsible, valid_from, valid_to, restriction_note | versionné |
| `guardian_permissions` | id, child_guardian_id, permission_code, granted, granted_by, valid_from, valid_to | droits fins par responsable |
| `emergency_contacts` | id, child_id, name, phone, relationship, priority, authorized_pickup | |
| `documents` | id, uuid, owner_type, owner_id, category, title, storage_path, sha256, mime, size, is_encrypted, visibility, uploaded_by, valid_until | privé, voir §2.10 |
| `child_antenne_scope` | (vue) | calculée |

### 2.3 Dossier clinique (0007–0010)
| Table | Colonnes clés |
|---|---|
| `child_care_team` | id, child_id, staff_id, role_in_care, valid_from, valid_to — **base de l'accès par enfant** |
| `child_needs` | id, child_id, category, 🔒description, visibility |
| `medical_records` | id, child_id, 🔒allergies, 🔒treatments, 🔒history, updated_by — catégorie SENSIBLE |
| `assessment_templates` | id, specialty_id, name, schema_json, version |
| `assessments` | id, child_id, template_id, assessor_id, date, 🔒content, status, visibility, validated_at |
| `ppa` | id, child_id, version, status, start_date, review_date, validated_by, supersedes_id |
| `ppa_objectives` | id, ppa_id, domain, 🔒description, target_date, status, parent_visible_text |
| `reports` (bilans) | id, child_id, kind, period_start, period_end, 🔒content, status, visibility |
| `child_timeline_events` | (vue/matérialisée) |

### 2.4 Comportement et thérapies (0011–0013)
| Table | Colonnes clés |
|---|---|
| `behavior_observations` | id, child_id, author_id, observed_at, context, 🔒text, visibility |
| `behavior_events` | id, child_id, author_id, occurred_at, 🔒antecedent, 🔒behavior, 🔒consequence, frequency, duration_seconds, intensity, location, visibility |
| `specialties` | id, code, label |
| `staff_specialties` | staff_id, specialty_id |
| `therapy_plans` | id, child_id, specialty_id, therapist_id, start_date, end_date, status, ppa_objective_id |
| `therapy_sessions` | id, plan_id NULL, specialty_id, antenne_id, room_id, therapist_id, starts_at, ends_at, kind (`INDIVIDUELLE`,`COLLECTIVE`), status, billable |
| `session_participants` | session_id, child_id, attendance (`PRESENT`,`ABSENT`,`EXCUSE`), 🔒note |
| `session_reports` | id, session_id, child_id, 🔒content, status (`BROUILLON`,`VALIDE`), validated_at, visibility |
| `session_report_addenda` | id, report_id, 🔒content, author_id — corrections après validation |

### 2.5 Scolaire, planning (0014–0016)
`timetable_slots` (class_group_id, weekday, start, end, room_id, staff_id, subject), `attendance_sessions` (class_group_id, date, slot_id, taken_by), `attendances` (session_id, child_id, status `PRESENT|ABSENT|RETARD|EXCUSE`, minutes_late, reason_id, justification_document_id), `absence_reasons`, `activities`, `school_assessments`, `report_cards`, `appointments` (id, kind, antenne_id, starts_at, ends_at, room_id, status, requested_by_guardian_id, child_id, visibility), `appointment_participants` (appointment_id, participant_type, participant_id, response), `staff_availability`, `staff_leaves`, `replacements` (session_id, original_staff_id, replacement_staff_id, reason).
Contrainte de non-chevauchement : vérification transactionnelle (`SELECT … FOR UPDATE` sur créneaux du professionnel/salle) ; MySQL n'a pas de contrainte d'exclusion.

### 2.6 Personnel (0017)
`staff` (id, uuid, user_id, matricule, identité, coordonnées, function, hire_date, status), `staff_antennes` (staff_id, antenne_id, is_primary, valid_from, valid_to), `staff_diplomas`, `staff_contracts` (type, start, end, 🔒terms), `staff_history`. Salaires hors périmètre v1.

### 2.7 Finances — facturation (0018–0020)
| Table | Colonnes clés |
|---|---|
| `service_catalog` | id, code, label, category (`INSCRIPTION`,`SCOLARITE`,`MENSUALITE`,`THERAPIE`,`RESTAURATION`,`TRANSPORT`,`ACTIVITE`), revenue_account_id |
| `tariffs` | id, service_id, school_year_id, antenne_id NULL, amount, periodicity, valid_from, valid_to |
| `child_pricing` | id, child_id, service_id, kind (`REMISE`,`BOURSE`,`PRISE_EN_CHARGE`,`TARIF_PERSO`), value_type (`MONTANT`,`POURCENT`), value, payer_id NULL, valid_from, valid_to, approved_by |
| `payers` | id, type (`FAMILLE`,`EMPLOYEUR`,`ASSURANCE`,`ONG`,`AUTRE`), name, contact |
| `invoices` | id, uuid, number UNIQUE (NULL en brouillon), fiscal_year_id, antenne_id, payer_id, guardian_id NULL, status, issue_date, due_date, total, tax_total, paid_total, balance, kind (`FACTURE`,`AVOIR`), credit_for_invoice_id, idempotency_key UNIQUE |
| `invoice_lines` | id, invoice_id, child_id, service_id, description, qty, unit_price, discount, tax_rate, line_total, period_start, period_end |
| `payment_schedules` | id, invoice_id, due_date, amount, status |
| `sequences` | scope, year, last_value — PK (scope, year) |

### 2.8 Finances — trésorerie (0021–0024)
| Table | Colonnes clés |
|---|---|
| `financial_accounts` | id, antenne_id, type (`CAISSE`,`BANQUE`,`MOBILE_MONEY`), name, account_id (compte comptable), currency, is_active |
| `payments` | id, uuid, receipt_no UNIQUE, payer_id, guardian_id, financial_account_id, method (`ESPECES`,`VIREMENT`,`CHEQUE`,`MOBILE_MONEY`,`EN_LIGNE`), amount, received_at, status (`EN_ATTENTE`,`CONFIRME`,`ECHOUE`,`ANNULE`), confirmation_source (`CAISSIER`,`PRESTATAIRE`,`SAISIE_MANUELLE`), provider, provider_ref, idempotency_key UNIQUE, unallocated_amount |
| `payment_allocations` | id, payment_id, invoice_id, amount — Σ ≤ payment.amount ; Σ par facture ≤ total |
| `refunds` | id, payment_id, credit_note_id NULL, amount, reason, status, requested_by, approved_by, idempotency_key UNIQUE |
| `financial_transactions` | id, financial_account_id, direction (`IN`,`OUT`), amount, occurred_at, source_type, source_id, balance_after — **grand livre de trésorerie, append-only** |
| `account_transfers` | id, from_account_id, to_account_id, amount, occurred_at, reference |
| `suppliers` | id, name, contact, tax_id |
| `expense_categories` | id, name, expense_account_id |
| `expenses` | id, supplier_id, category_id, antenne_id, amount, date, status, document_id, financial_account_id |
| `cash_closings` | id, financial_account_id, date, counted_amount, expected_amount, difference, closed_by |
| `bank_statements`, `bank_statement_lines`, `reconciliations` | pointage ligne ↔ transaction |
| `webhook_events` | id, provider, event_id UNIQUE, payload, signature_valid, processed_at |

### 2.9 Comptabilité (0025–0027)
| Table | Colonnes clés |
|---|---|
| `accounting_fiscal_years` | id, label, start_date, end_date, status (`OUVERT`,`CLOTURE`) |
| `accounting_periods` | id, fiscal_year_id, month, status (`OUVERTE`,`CLOTUREE`) |
| `accounts` | id, code, label, class (1–9), parent_id, type, is_active, allow_manual_posting, referentiel_version |
| `journals` | id, code UNIQUE, label, kind (`VT`,`BQ`,`CA`,`OD`,`AN`) |
| `journal_entries` | id, uuid, journal_id, period_id, entry_no, entry_date, label, status (`BROUILLON`,`VALIDEE`), source_type, source_id, reversal_of_id, validated_by, validated_at, total_debit, total_credit |
| `journal_entry_lines` | id, entry_id, account_id, third_party_type/id, debit, credit, label, antenne_id, analytic_code — CHECK `(debit=0) <> (credit=0)`, `debit>=0`, `credit>=0` |
| `posting_rules` | id, event_type, journal_id, debit_account_id, credit_account_id, condition_json |
| Vues | `v_general_ledger`, `v_trial_balance`, `v_aged_balance` |

Index unique `(journal_id, period_id, entry_no)`. Ni UPDATE ni DELETE sur `journal_entries/lines` validées (triggers si possible, sinon policy + `accounting:verify`).

### 2.10 Transport, restauration (0028)
`vehicles`, `drivers` (lié `staff`), `routes`, `route_stops`, `route_children` (child_id, stop_id, valid_from/to), `transport_attendances`, `transport_incidents`, `vehicle_maintenance`, `meals`, `menus`, `menu_items`, `dietary_restrictions` (child_id, kind, label — **projection minimale** des allergies, alimentée volontairement, pas lecture du dossier médical), `meal_attendances`.

### 2.11 Communication, consentement, conformité (0029–0031)
| Table | Colonnes clés |
|---|---|
| `notifications` | id, user_id, type, title, body (sans donnée de santé), link, read_at |
| `notification_queue` | id, channel, recipient, payload, status, attempts, available_at, sent_at |
| `messages_threads` | id, child_id NULL, antenne_id, subject, created_by |
| `messages` | id, thread_id, sender_user_id, 🔒body, created_at, read_by |
| `announcements` | id, audience_json, title, body, publish_at |
| `consent_types` | id, code, label, version, text |
| `consents` | id, child_id, guardian_id, consent_type_id, status (`ACCORDE`,`REFUSE`,`RETIRE`), given_at, withdrawn_at, evidence_document_id, ip — **append-only** |
| `data_requests` | id, subject_type/id, kind (`ACCES`,`RECTIFICATION`,`SUPPRESSION`,`OPPOSITION`), status, due_at, handled_by |
| `retention_rules` | id, entity_type, years, action (`ARCHIVER`,`SUPPRIMER`,`ANONYMISER`), legal_basis_note |
| `archives` | id, entity_type, entity_id, archived_at, reason |
| `audit_logs` | id, user_id, action, entity_type, entity_id, antenne_id, ip, user_agent, before_json, after_json, created_at — **append-only** |
| `access_logs` | id, user_id, child_id, resource, purpose, created_at — consultations sensibles |
| `jobs`, `failed_jobs` | file SQL |
| `schema_migrations` | |

## 3. Relations principales

```text
establishments 1─N antennes 1─N (rooms, services, classes_groups, enrollments, invoices, accounts financiers)
users 1─0..1 staff        users 1─0..1 guardians
children N─N guardians (via child_guardians, versionné) ── guardian_permissions
children 1─N enrollments / child_antenne_history / child_care_team / assessments / ppa / reports / behavior_* / therapy_*
children 1─N invoice_lines ; invoices N─1 payers ; payments N─N invoices (payment_allocations)
invoices/payments/refunds/expenses ─(source)→ journal_entries 1─N journal_entry_lines N─1 accounts
```

## 4. Règles de suppression et d'archivage

| Catégorie | Règle |
|---|---|
| Finance, compta, audit, consentements | Jamais supprimés ; annulation/contrepassation |
| Enfant | `deleted_at` impossible si pièces financières ; statut `SORTI` puis `ARCHIVE` ; suppression/anonymisation par procédure `retention` validée par la direction et le DPO, uniquement si autorisée légalement |
| Données cliniques | Conservées selon `retention_rules` (durée à valider juridiquement) |
| Utilisateurs | Désactivation, jamais suppression (références d'audit) |
| Fichiers | Suppression physique seulement via procédure de rétention, enregistrée |

## 5. Points à valider avant migrations

- Triggers autorisés par Likuid ? Version exacte MySQL/MariaDB (CHECK appliqués seulement ≥ 8.0.16 / ≥ 10.2).
- TVA applicable aux prestations (colonne `tax_rate` prévue, valeur par défaut 0).
- Granularité exacte du plan comptable et des états financiers (voir open-questions).

## 15. État d'implémentation (Phase 7a — internat)

Migration `0025_internat` : `boarding_admissions` (une admission **active** par enfant : `UNIQUE(child_id, active_key)` ; contrainte d'état ACTIVE/ENDED, motif de sortie obligatoire ; notes chiffrées, finalité `boarding`), `boarding_entries` (entrées **immuables**, contenu chiffré ; `CHECK` : la santé reste toujours `TEAM`, tout partage porte qui/quand/pourquoi ; rectification par `corrects_id`), `boarding_nights` (appel du soir, une ligne par admission et par nuit). Rattrapage : droit `portal.boarding.view` pour les liens avec autorité parentale. Garde-fou ajouté au transfert d'enfants : refusé tant qu'une admission d'internat est active.

Migration `0026_internat_complements` : catégorie `INTERNAT` ajoutée au catalogue (compte de produit 7067, référentiel simplifié à valider par l'expert-comptable) ; `boarding_billing` (mode `FORFAIT`|`JOURS`, service, payeur, prix facultatif) et `boarding_billing_runs` (`UNIQUE(admission_id, period)` : génération idempotente, brouillons de facture uniquement) ; `boarding_reports` (contenu chiffré, circuit BROUILLON→SOUMIS→VALIDE, `CHECK validated_by <> author_id`, publication motivée et retirable) et `boarding_report_log` ; `boarding_staff_shifts` (`UNIQUE(user_id, shift_date, shift_type)`, statut PREVU/PRESENT/ABSENT) ; `boarding_activities` (aucune donnée d'enfant).

## 14. État d'implémentation (Phase 5b)

Migration `0024_circuit_seance_reponses` : `clinical_records` + `submitted_at`, `validated_by` (CHECK `validated_by` ≠ `author_id`, FK), statuts BROUILLON/SOUMIS/VALIDE ; `clinical_review_log` (SUBMIT/VALIDATE/RETURN, motif) ; `record_replies` (REPONSE/DOMICILE/SIGNALEMENT, corps chiffré finalité `message`, `seen_at`) ; `record_reads` (confirmation de lecture par responsable) ; `notification_preferences` (e-mail activé ou non). Rattrapage : droit `portal.followups.reply` accordé aux liens actifs avec autorité parentale.

## 13. État d'implémentation (Phase 5)

Migration `0023_portail_parents` : `guardian_invitations` (jeton **haché** SHA-256, expiration 72 h, usage unique), `portal_requests` (type RDV/ATTESTATION/COORDONNEES/ABSENCE ; message et réponse **chiffrés**, finalité `message`), `message_threads` + `messages` (un fil par enfant, responsable et service ; corps chiffrés), `notifications` (canaux PORTAL/EMAIL, file SQL avec tentatives et prochaine tentative ; contenu générique, jamais de donnée de santé). Contrainte `UNIQUE(guardians.user_id)` : un compte = un responsable. Les droits par lien restent dans `guardian_permissions` (historisés, Phase 2).
Différé : pièces jointes de messagerie, demandes de RDV créant directement un `appointments` (`requested_by_guardian_id` reste réservé), préférences de notification par canal.

## 12. État d'implémentation (Phase 4c)

Migrations `0021_rh_paie` (`staff_contracts`, `payroll_runs`, `payroll_lines`) et `0022_abonnements` (`child_subscriptions`, `subscription_billing`). Garde-fous SQL : un seul contrat actif par personne (`active_key`), `net = gross − deductions`, retenues ≤ brut, une paie par antenne et par période, validateur ≠ préparateur, paie validée ⇒ écriture liée, paie payée ⇒ payeur, compte et écriture, un seul abonnement actif par enfant et service, `UNIQUE (subscription_id, period)` pour l'idempotence de la facturation mensuelle. Les salaires sont des données sensibles : accès restreint par permission et antenne, jamais dans le journal d'audit.

## 11. État d'implémentation (Phase 4b)

Migrations `0019_depenses_tresorerie` (`suppliers`, `expenses`, `expense_payments`, `financial_transfers`, `cash_closings`) et `0020_immuabilite_decaissements` (6 triggers : décaissements, transferts et clôtures en ajout seul ; avec la 4a, 12 triggers attendus par `accounting:verify`). Garde-fous SQL : `ck_exp_four_eyes` (approbateur ≠ demandeur), `paid_total <= amount`, dépense approuvée ⇒ écriture liée, `from_account_id <> to_account_id`, écart de caisse ⇒ explication d'au moins 5 caractères, une clôture par caisse et par jour. Les dépenses ne sont jamais supprimées ; une dépense approuvée ne se modifie pas.

## 10. État d'implémentation (Phase 4a)

Migrations `0015_comptabilite` (`accounting_fiscal_years`, `accounting_periods`, `accounts`, `journals`, `posting_accounts`, `journal_entries`, `journal_entry_lines`), `0016_facturation` (`payers`, `service_catalog`, `tariffs`, `invoices`, `invoice_lines`), `0017_tresorerie` (`financial_accounts`, `payments`, `payment_allocations`, `refunds`, `financial_transactions`), `0018_immuabilite_comptable` (6 triggers `BEFORE UPDATE/DELETE` sur `journal_entries`, `journal_entry_lines`, `financial_transactions`).
Garde-fous en base : `CHECK total_debit = total_credit > 0`, une seule des deux colonnes débit/crédit non nulle par ligne, `CHECK paid_total + credited_total <= total`, `CHECK allocated_total + refunded_total <= amount`, `ck_pay_remote` (Mobile Money / en ligne jamais `CONFIRME` sans `confirmation_source = 'PRESTATAIRE'` et référence), `ck_rf_four_eyes` (`decided_by <> requested_by`), clés uniques d'idempotence, `UNIQUE (source_type, source_id)` sur les mouvements de trésorerie, un seul contrepassement par écriture. Montants : BIGINT en unité mineure (XOF). Les écritures n'existent jamais à l'état de brouillon : elles naissent validées. Les brouillons de facture (non comptabilisés) peuvent perdre des lignes ; aucune écriture, facture émise, paiement ou mouvement n'est jamais supprimé. Les triggers sont isolés dans une migration à part : si l'hébergeur refuse `CREATE TRIGGER`, `accounting:verify` le signale et l'immuabilité repose alors sur l'application.

## 9. État d'implémentation (Phase 3b)

Migrations `0012_modeles_evaluation` (`assessment_templates` versionnée, `clinical_records.template_id`), `0013_emploi_du_temps_scolaire` (`timetable_slots`, `school_grades`, `report_cards`), `0014_rendez_vous_conges` (`appointments`, `appointment_participants`, `staff_leaves`, `session_replacements`).
Points de conception : notes stockées en **centièmes** (`score_x100`, jamais de flottant) avec `CHECK score ≤ max` ; commentaires, appréciations et notes de rendez-vous chiffrés (usages `school` et `appointment`) ; `CHECK (published_at IS NULL OR status = 'VALIDE')` interdit la publication d'un bulletin non validé ; `staff_leaves.kind` limité à CONGE/FORMATION/ABSENCE (aucun motif de santé du personnel) ; `appointments.requested_by_guardian_id` réservé à la Phase 5 ; un seul modèle actif par nom via `active_key`. La table `specialties` n'est pas créée (les spécialités restent une constante applicative).

## 8. État d'implémentation (Phase 3)

Migrations `0007_equipe_dossier_clinique` (`child_care_team`, `clinical_records`, `clinical_record_addenda`, `clinical_visibility_log`, `break_glass_grants`), `0008_ppa` (`ppa`, `ppa_objectives`), `0009_seances` (`therapy_sessions`, `session_participants`), `0010_presences` (`class_group_staff`, `attendance_sessions`, `attendances`).
Écarts par rapport à la conception : les observations, événements ABC, évaluations, bilans, comptes rendus de séance et données médicales partagent **une seule table** `clinical_records` (colonne `kind`) pour appliquer une politique d'accès et de chiffrement unique ; les modèles d'évaluation (`assessment_templates`) et les spécialités (`specialties`) ne sont pas créés (différés) ; le « personnel » est représenté par `users` (le module Personnel arrive en Phase 4). Toute colonne `*_enc` est chiffrée (libsodium, usage `clinical`, clé versionnée). Colonnes `active_key` NULL/1 pour « une seule ligne active » (équipe, PPA).

## 7. État d'implémentation (Phase 2)

Migrations `0004_enfants` (`sequences`, `children`, `child_status_history`, `enrollments`, `child_transfers`), `0005_responsables_legaux` (`guardians`, `child_guardians`, `guardian_permissions`, `emergency_contacts`), `0006_documents` (`documents`). Contraintes d'unicité « une seule ligne active » via colonnes générées/clés (`active_key`, `pending_key`). La pièce d'identité du responsable est chiffrée (usage `guardian_id`) ; les fichiers sont chiffrés (usage `document`). Tables de consentement : reportées à la Phase 5.

## 6. État d'implémentation (Phase 1)

Migrations appliquées et testées sur MariaDB 10.11 : `0001_organisation_et_acces`, `0002_audit`, `0003_structure_administrative`.

Écarts par rapport à la conception initiale :
- `users` : ajout de `display_name`, `mfa_last_step` (anti-rejeu TOTP), `password_changed_at` (révocation des autres sessions) ; `mfa_secret` stocké chiffré (libsodium, usage `mfa`).
- `roles` : ajout de `requires_mfa` ; `uuid` pour les URL.
- `settings` : colonnes `setting_key` / `setting_value` (`key` est un mot réservé).
- `user_roles` / `user_antennes` : affectations historisées (`valid_from` / `valid_to`), jamais écrasées.
- Tables des domaines suivants (enfants, clinique, finance, compta…) : **non créées**.
- Contraintes `CHECK` : posées ; effectives sur MariaDB ≥ 10.2 et MySQL ≥ 8.0.16 (à confirmer sur l'hébergeur).

## 16. État d'implémentation (Phase 7b — formation AESH)
Migration `0027_formation_aesh` (contraintes préfixées `*_ah_*`) : catégorie `FORMATION` (compte 7068, référentiel simplifié à valider) ; `aesh_cohorts` (vagues, capacité, frais), `aesh_candidates` (adultes ; notes chiffrées), `aesh_enrollments` (candidature → ADMIS/REFUSE/ABANDON ; résultat proposé/validé, `CHECK` validateur ≠ proposeur ; payeur et facture liés), `aesh_courses`, `aesh_sessions`, `aesh_attendance`, `aesh_assessments` (barème entier, coefficient), `aesh_grades` (centièmes de points), `aesh_internships` (stage, rapport, soutenance, notes sur 20 en centièmes), `aesh_certificates` (numéro unique `ATT-AESH-AAAA-NNNN`, révocation motivée, jamais supprimée), `aesh_materials` (liens https uniquement). Aucune donnée d'enfant dans ces tables.

## 17. État d'implémentation (Phase 7c — soutien scolaire)
Migration `0028_soutien_scolaire` (contraintes préfixées `*_sps_*`) : `support_groups` (atelier par antenne et année, matière, capacité), `support_group_staff`, `support_members` (un enfant peut suivre plusieurs ateliers, en plus de sa classe ; `CHECK` d'état), `support_sessions`, `support_attendance` (aucun motif libre), `support_objectives` (texte chiffré ; `CHECK` : visible des parents seulement avec motif, auteur et date de partage). Bulletins et notes restent ceux de la Phase 3b (classes).

## 18. État d'implémentation (Phase 7d — loisirs)
Migration `0029_loisirs` (contraintes préfixées `*_lei_*`) : `leisure_events` (antenne, type, date, horaires, lieu, description courte, capacité, autorisation exigée, statut PLANIFIE/ANNULE), `leisure_event_staff`, `leisure_registrations` (une inscription active par enfant et événement via `active_key` ; statut d'autorisation EN_ATTENTE/OBTENUE/REFUSEE ; CHECK : toute décision porte lien responsable, auteur et date), `leisure_attendance` (PRESENT/ABSENT, sans motif libre). Aucun montant. Droit parent `portal.leisure.view` rattrapé pour les liens actifs avec autorité parentale.

Migration `0030_loisirs_tarif_portail` (décisions Q29) : `leisure_events.fee` (BIGINT ≥ 0, 0 = gratuit) ; `leisure_registrations.invoice_id` (brouillon de facture, une seule par inscription) et `registered_via` (STAFF/PORTAL) ; droit parent `portal.leisure.register` rattrapé pour les liens avec autorité parentale.

## 19. État d'implémentation (Phase 7e — interventions scolaires)
Migration `0031_interventions_scolaires` (contraintes préfixées `*_sch_*`) : `school_partners` (établissement par antenne, contact minimal, ACTIF/INACTIF), `school_missions` (date, horaires, objectif court, PLANIFIEE/REALISEE/ANNULEE), `school_mission_staff`, `school_mission_children` (facultatif), `school_mission_reports` (un rapport par mission, contenu chiffré finalité `intervention`, BROUILLON/SOUMIS/VALIDE ; CHECK quatre yeux : relecteur ≠ auteur). Aucun montant.

Migration `0032_interventions_partage_parents` : `school_mission_reports.parent_visible/share_reason/shared_by/shared_at` ; CHECK : partage seulement si validé, avec motif, auteur et date ; droit parent `portal.intervention.view` rattrapé.

## 20. État d'implémentation (Phase 7f — coaching parental)
Migration `0033_coaching_parental` (contraintes `*_cch_*`) : `coaching_cases` (un seul dossier OUVERT par enfant via `active_key`, objectif chiffré, coach, CHECK statut/clôture), `coaching_notes` (type ENTRETIEN/APPEL/VISITE/AUTRE, texte chiffré, partage parents avec CHECK motif+auteur+date), `coaching_workshops` (formations parentales : date, horaires, lieu, capacité, formateur, PLANIFIE/ANNULE), `coaching_registrations` (inscription d'un **responsable légal**, unique par formation tant qu'active, présence PRESENT/ABSENT avec enregistreur obligatoire par CHECK, origine STAFF/PORTAL). Les rendez-vous de coaching utilisent le module existant. Aucune facturation (Q31).

Migration `0034_coaching_tarif_lien` : `coaching_workshops.fee` (BIGINT, 0 = gratuit, CHECK ≥ 0) et `connection_url` (https facultatif, 255 car.) ; `coaching_registrations.invoice_id` (FK `invoices`, un brouillon par inscription).

## 21. État d'implémentation (Phase 7g — site public)
Migration `0035_site_public` (contraintes `*_pub_*`) : `antennes.public_listed` (affichage public sur choix) ; `site_content` (PAGE ou NEWS, BROUILLON/PUBLIE/ARCHIVE, `live_key` unique par page publiée, CHECK : publié par un autre que l'auteur) ; `public_requests` (CONTACT/PREINSCRIPTION/RDV, contenu chiffré, consentement daté, empreinte d'IP salée, statuts avec traitant obligatoire) ; `site_form_attempts` (anti-abus, purgées à 30 jours). Réglages dans `settings` : `site.enabled`, `site.request_retention_months`.

Migration `0037_site_cms` : `site_pages` (uuid, `slug` unique contraint par CHECK à `[a-z0-9-]` sans tirets doubles, titre, `banner_photo`/`banner_intro`, `is_system` ; les 5 pages du socle ne peuvent être retirées, `retired_at` réserve l'adresse) et `site_menu_items` (uuid, `parent_id` auto-référencé, `kind` PAGE|SYSTEM|GROUP, `target`, `label`, `position`, `is_visible` ; CHECK : une rubrique n'a ni cible ni parent). Menu initial = menu précédemment codé en dur.

## 22. État d'implémentation (Phase 7h — WhatsApp)
Migration `0036_whatsapp` (contraintes `*_wha_*`) : `whatsapp_consents` (un consentement PENDING/ACTIVE par responsable via `active_key`, numéro chiffré + empreinte HMAC pour le STOP, code haché, expiration et essais, motif de retrait PARENT/STOP/STAFF/EXPIRE) ; `whatsapp_messages` (NOTIFICATION ou CODE ; QUEUED/SENT/DELIVERED/READ/FAILED ; CHECK : SENT, DELIVERED et READ exigent un identifiant prestataire, DELIVERED/READ exigent leur date). La table `notifications` est inchangée (canaux PORTAL et EMAIL).

Migration `0038_site_self_publish` : `site_content.self_published` ; la contrainte `ck_pub_c_publish` accepte un publicateur identique à l'auteur uniquement si `self_published = 1` ; réglage `site.four_eyes` (0 par défaut : une seule personne gère le site ; à réactiver dès qu'une seconde personne est habilitée).

Migration `0039_site_media` : `site_media` (uuid, nom, texte alternatif, dimensions bornées par CHECK, taille, empreinte SHA-256, `rights_confirmed_at`, auteur, `retired_at`) ; `site_pages.banner_photo` passe à VARCHAR(48) (clé de bibliothèque ou `media:<uuid>`). Fichiers hors base : `<SITE_MEDIA_DIR>/<uuid>.jpg`.
