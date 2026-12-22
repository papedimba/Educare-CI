# Spécifications fonctionnelles — EDUCARE CI

Version 0.1 (Phase 0) — à valider. Les identifiants `FN-xx` servent à la traçabilité vers la roadmap et les tests.

## 1. Principes transverses

- **T1 Périmètre antenne** : toute donnée métier porte un `antenne_id` (ou se rattache à un enfant qui en porte un). Tout utilisateur a une liste d'antennes autorisées ; les listes, recherches, statistiques et exports sont filtrés par ce périmètre côté serveur.
- **T2 Accès par enfant** : l'accès à un dossier clinique exige (permission du rôle) ET (antenne autorisée) ET (lien de prise en charge : affectation à l'enfant, ou rôle de direction avec journalisation renforcée). Pas d'accès « tout dossier ».
- **T3 Visibilité de l'information** : chaque enregistrement partageable porte un niveau : `PRIVATE_AUTHOR` (auteur seul), `TEAM` (équipe de prise en charge), `INSTITUTION` (personnel habilité), `GUARDIAN_SHARED` (partagé aux responsables, selon leurs droits). Défaut = niveau le plus restrictif. Passage à `GUARDIAN_SHARED` = action explicite d'un professionnel habilité, journalisée.
- **T4 Historisation** : transferts, affectations, inscriptions, consentements, droits des responsables : jamais écrasés, versionnés avec dates de validité.
- **T5 Audit** : création/modification/validation/suppression logique/export/consultation sensible → `audit_logs` (qui, quoi, quand, IP, avant/après pour les modifications).
- **T6 Suppression** : logique pour le métier ; interdite pour finance, compta, audit, consentements.
- **T7 Langue** : textes via fichiers de traduction (`fr` seul livré).
- **T8 Aucun diagnostic automatique** : le système n'interprète pas les données cliniques.

## 2. Modules

### M1 — Administration générale
- FN-101 Paramètres généraux (nom, logo, devise XOF, fuseau, numérotations).
- FN-102 Établissement principal et antennes (CRUD, activation/désactivation, ajout sans refonte).
- FN-103 Années scolaires (ouverture, clôture, une active) ; exercices comptables liés mais distincts.
- FN-104 Salles, groupes, classes, services par antenne.
- FN-105 Utilisateurs, rôles configurables, permissions, périmètres antenne.
- FN-106 Paramétrage : spécialités, types de prestation, motifs d'absence, catégories de documents, durées de conservation.

### M2 — Gestion des enfants
- FN-201 Préinscription (formulaire interne, saisie par secrétariat ; formulaire public optionnel plus tard avec captcha, sans donnée de santé).
- FN-202 Admission : statuts `PREINSCRIT → EN_EVALUATION → ADMIS | REFUSE | LISTE_ATTENTE`, motif et décideur tracés.
- FN-203 Inscription et réinscription par année scolaire ; historique des inscriptions.
- FN-204 État civil, photo (stockage privé), coordonnées, langues parlées.
- FN-205 Responsables légaux (N par enfant) avec lien, autorité parentale, droits fins (voir M8), contacts d'urgence, personnes autorisées à récupérer l'enfant.
- FN-206 Documents administratifs (acte de naissance, certificats, assurances…) en stockage privé, type, validité.
- FN-207 Affectation à une antenne ; **transfert** inter-antennes avec date d'effet, motif, validation, conservation de l'historique, bascule des droits d'accès et des affectations d'équipe.
- FN-208 Identifiant enfant unique non parlant (matricule) généré par le système.

### M3 — Dossier individuel
- FN-301 Dossier centralisé : général, historique scolaire, accompagnements, besoins spécifiques, évaluations, objectifs, PPA, bilans, documents professionnels, chronologie des évolutions.
- FN-302 Évaluations : modèles configurables (grille, échelle), date, évaluateur, **niveau de visibilité**, signature/validation.
- FN-303 PPA : objectifs SMART, domaines, responsables, échéances, révisions versionnées, statut (brouillon/validé/clos), version « communicable aux parents » distincte de la version interne.
- FN-304 Bilans périodiques (rédigés, validés, partageables).
- FN-305 Données médicales (allergies, traitements, antécédents) : catégorie `SENSIBLE`, chiffrement applicatif, permission dédiée, journal de chaque consultation.
- FN-306 Chronologie unifiée (lecture seule) des événements du dossier selon droits.

### M4 — Suivi comportemental
- FN-401 Observations quotidiennes rattachées à un enfant et un auteur.
- FN-402 Événement ABC : antécédent, comportement, conséquence, + contexte, fréquence, durée, intensité (échelle configurable), lieu, personnes présentes.
- FN-403 Évolution : courbes par indicateur sur période (graphique), sans interprétation automatique.
- FN-404 Commentaires professionnels ; visibilité T3 (défaut `TEAM`).

### M5 — Thérapies et accompagnements
- FN-501 Spécialités configurables (psychologie, orthophonie, psychomotricité, ergothérapie, kinésithérapie, psychopédagogie, éducatif, infirmier, autres).
- FN-502 Fiche de suivi par enfant et spécialité ; objectifs liés au PPA.
- FN-503 Séances individuelles et collectives (participants, présence, durée, compte rendu).
- FN-504 Compte rendu : brouillon → validé (verrouillé, corrections par addendum).
- FN-505 Bilans périodiques par spécialité ; historique des interventions.
- FN-506 Chaque séance réalisée peut alimenter la facturation (prestation) selon la tarification de l'enfant.

### M6 — Gestion scolaire
- FN-601 Classes/groupes, affectations enfants et enseignants par année.
- FN-602 Emplois du temps (créneaux, salles, intervenants, détection de conflits).
- FN-603 Présences/absences/retards (appel par groupe, mobile), motifs, justificatifs ; notification aux responsables.
- FN-604 Activités.
- FN-605 Évaluations adaptées et bulletins/bilans (modèles configurables, export PDF).
- FN-606 Suivi pédagogique.

### M7 — Planning et rendez-vous
- FN-701 Calendrier général et par professionnel/salle/enfant.
- FN-702 Disponibilités et indisponibilités ; congés alimentent le planning.
- FN-703 Rendez-vous parents (demande depuis le portail → validation → confirmation), séances, réunions pluridisciplinaires.
- FN-704 Conflits : un professionnel, une salle, un enfant ne peuvent être sur deux créneaux simultanés (contrôle transactionnel, pas seulement UI).
- FN-705 Remplacements (reprise des séances d'un absent par un autre professionnel, notification).
- FN-706 Rappels de rendez-vous (interne, e-mail ; SMS/WhatsApp quand prestataire choisi).

### M8 — Portail parents (version complète)
- FN-801 Comptes parents distincts des comptes personnel, invitation par le secrétariat (lien à usage unique), MFA recommandée.
- FN-802 Un parent voit plusieurs enfants ; un enfant a plusieurs responsables aux droits différents.
- FN-803 **Droits par responsable et par enfant** (matrice `guardian_permissions`) : voir présences, voir rendez-vous, voir suivis communicables, voir documents, voir factures, payer, demander RDV, messagerie, recevoir notifications.
- FN-804 Consultation : présences/absences, rendez-vous, suivis `GUARDIAN_SHARED`, documents partagés, factures, paiements, reçus.
- FN-805 Paiement en ligne **uniquement** quand un prestataire est intégré et contractualisé ; sinon affichage des modalités de paiement.
- FN-806 Demandes de rendez-vous, demandes administratives (attestation, changement de coordonnées, justification d'absence) avec suivi de statut.
- FN-807 Messagerie parent ↔ établissement (fil par enfant et par service), pièces jointes contrôlées.
- FN-808 Notifications (portail, e-mail ; extensible SMS/WhatsApp).
- FN-809 Téléchargement de documents autorisés (liens signés à durée courte, journalisés).
- FN-810 Séparation de parents : un responsable peut être restreint (ex. droit de visite uniquement) ; toute restriction est historisée.
- FN-811 Jamais accessibles : notes privées, évaluations confidentielles, observations internes, données médicales sauf partage explicite.

### M9 — Finances et comptabilité
Trois couches séparées : **facturation** (créance), **encaissement/décaissement** (trésorerie), **comptabilisation** (écritures).

*Facturation*
- FN-901 Catalogue de prestations (inscription, scolarité, mensualité, thérapie, restauration, transport, activités) avec tarifs par année scolaire et antenne.
- FN-902 Tarification personnalisée par enfant (remise, bourse, prise en charge par tiers payeur : employeur, assurance, ONG).
- FN-903 Génération de factures individuelles et groupées (famille), échéanciers, numérotation continue sans trou par exercice, statut `BROUILLON → EMISE → PARTIELLEMENT_PAYEE → PAYEE | ANNULEE`.
- FN-904 Avoirs (notes de crédit) liés à la facture d'origine ; une facture émise n'est jamais modifiée, seulement annulée par avoir.
- FN-905 Facturation récurrente mensuelle par cron, idempotente (clé enfant+période+prestation).

*Encaissements*
- FN-910 Modes : espèces, virement, chèque, Mobile Money (saisie manuelle de la référence), en ligne (prestataire).
- FN-911 Paiements partiels, anticipés (acompte non affecté → crédit famille), affectation manuelle/automatique (plus ancienne échéance d'abord) à une ou plusieurs factures.
- FN-912 Reçu automatique numéroté (PDF).
- FN-913 Remboursements (lié à un paiement, motif, validation par deux personnes au-delà d'un seuil).
- FN-914 Protection double soumission : clé d'idempotence + verrou transactionnel.
- FN-915 Mobile Money : statuts `INITIE → EN_ATTENTE → CONFIRME | ECHOUE | EXPIRE` ; `CONFIRME` posé uniquement par callback vérifié (signature) ou interrogation API du prestataire. Une saisie manuelle est marquée `SAISIE_MANUELLE`, à rapprocher.

*Dépenses et trésorerie*
- FN-920 Fournisseurs, catégories de dépenses, dépenses avec justificatif, workflow `SAISIE → VALIDEE → PAYEE`.
- FN-921 Comptes financiers (caisses, banques, mobile money) par antenne, soldes calculés depuis les mouvements (non saisis).
- FN-922 Transferts entre comptes (double mouvement atomique).
- FN-923 Journal de caisse et de banque ; clôture de caisse journalière (comptage, écart).
- FN-924 Rapprochement bancaire (import relevé CSV, pointage).
- FN-925 Suivi des impayés, relances (liste, courrier PDF, notification).

*Comptabilité*
- FN-930 Plan comptable SYSCOHADA révisé (modèle initial paramétrable, **à valider par un expert-comptable**).
- FN-931 Exercices et périodes ; états `OUVERT → CLOTURE_PERIODE → CLOTURE`.
- FN-932 Journaux (ventes, banque, caisse, opérations diverses, à-nouveaux).
- FN-933 Écritures en partie double ; états `BROUILLON → VALIDEE`; validation refusée si Σdébit ≠ Σcrédit, période close, compte inactif.
- FN-934 Une écriture validée est immuable ; correction = contrepassation (écriture inverse liée) puis nouvelle écriture.
- FN-935 Génération automatique des écritures depuis facture, encaissement, remboursement, dépense, transfert (règles de comptabilisation paramétrables). Lien source ↔ écriture bidirectionnel.
- FN-936 Grand livre, balance générale, balance âgée des familles, états financiers (bilan, compte de résultat — format à valider), exports CSV/Excel/PDF.
- FN-937 Clôture de période : verrouillage ; réouverture réservée et journalisée.
- FN-938 Séparation des droits : facturation / caisse / trésorerie / comptabilité / administration.

### M10 — Personnel
- FN-1001 Fiche (identité, coordonnées, diplômes, qualifications, spécialités, fonctions), contrats (type, dates, historique d'avenants), affectations multi-antennes.
- FN-1002 Congés (demande → validation), absences, planning, historique professionnel.
- FN-1003 Données RH = permission dédiée ; salaires **hors périmètre initial** (voir open-questions).

### M11 — Transport et restauration
- FN-1101 Véhicules, chauffeurs, circuits, points de ramassage, affectation enfants, présences (montée/descente), incidents, entretien (échéances).
- FN-1102 Menus, repas, régimes, allergies (alimentées par données médicales avec droit restreint — le service restauration ne voit que « allergie : arachide », pas le dossier), présences repas, coûts.
- FN-1103 Lien optionnel avec facturation (abonnement transport/cantine).

### M12 — Communication et notifications
- FN-1201 Notifications internes ; annonces ciblées (antenne, service, groupe) ; alertes ; rappels.
- FN-1202 Messagerie interne et parents, historique conservé.
- FN-1203 Canaux : portail + e-mail (SMTP) en v1 ; interface `NotificationChannel` pour SMS/WhatsApp ultérieurs ; file SQL + cron ; journal d'envoi.
- FN-1204 Préférences de notification par utilisateur ; contenu des notifications **sans donnée de santé** (« un nouveau document est disponible »).

### M13 — Rapports et statistiques
- FN-1301 Effectifs par antenne/âge/service ; présences/absences ; activités ; accompagnements ; personnel.
- FN-1302 Indicateurs financiers : facturé, encaissé, impayés, dépenses, trésorerie.
- FN-1303 Tableaux de bord par rôle ; consolidation si périmètre multi-antennes.
- FN-1304 Exports PDF (Dompdf) et Excel (PhpSpreadsheet), journalisés ; petits effectifs (<5) masqués dans les statistiques cliniques exportables.

## 3. Hors périmètre initial (à confirmer)

Paie et déclarations sociales, télémédecine, application mobile native, import de données historiques existantes, signature électronique légale, intégration DGI/télédéclaration.

## 4. Exigences non fonctionnelles

- Performance : listes paginées côté serveur (≤50 lignes), index sur toutes les clés de recherche ; pages < 2 s sur connexion 3G dégradée pour parcours parent.
- Disponibilité : sauvegarde quotidienne, restauration testée.
- Accessibilité : contrastes AA, navigation clavier, libellés explicites.
- Compatibilité : navigateurs évolutifs des 3 dernières années, Android bas de gamme inclus.

## Réunion collective des parents

Une personne ayant `appointments.manage` planifie une réunion pour toute une antenne ou une classe (`/planning/meetings`). Les responsables avec un lien actif et le droit « rendez-vous » la voient dans leur Espace Parents et répondent ; ceux qui ont un compte et le droit « notifications » sont prévenus (création, annulation). Le personnel voit les réponses par responsable et le nombre de responsables sans compte. Le lieu est un texte libre : aucun contrôle d'occupation de salle.
