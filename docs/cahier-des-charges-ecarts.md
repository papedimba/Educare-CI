# Cahier des charges CESPSY — traçabilité et écarts

Source : « Cahier des charges — plateforme numérique intégrée CESPSY » (Direction générale, reçu après la Phase 5). Ce document rapproche chaque exigence de l'état réel du dépôt.
Mise à jour **fin de Phase 5b** : les lignes marquées « 5b » sont implémentées et testées (`ReviewCircuitTest`).
Légende : ✅ couvert · 🟡 partiel · ❌ absent · ⏸ hors code (hébergement/organisation). La colonne « Phase » indique où l'écart est traité.

## 1. Fonctionnel

| § | Exigence | État | Détail / phase |
|---|---|---|---|
| 4.1 | Site internet public (vitrine, actualités, formulaires de préinscription et de RDV) | ✅ | **7g** (pages, actualités, formulaires en file de modération, antispam). Désactivé par défaut ; images, e-mail d'accusé de réception et domaine différés (Q32). |
| 4.2 | Gestion enfants, parents, tuteurs, personnels, partenaires | 🟡 | Enfants, responsables, personnel : ✅. Partenaires : ✅ établissements scolaires partenaires (7e) ; autres types de partenaires non couverts. |
| 4.2 | Contrats, présences, absences, congés, emplois du temps | ✅ | Phases 2–4c. |
| 4.2 | Réunions, courriers, documents, archives, suivi des tâches | 🟡 | Rendez-vous et documents d'enfants ✅ ; courrier/GED institutionnelle et tâches ❌. |
| 4.3 | Identifiant unique, prévention des doublons | ✅ | Matricule + détection d'identité. |
| 4.3 | Identité, responsables, urgences, admission, documents | ✅ | Phase 2. |
| 4.3 | Évaluations, bilans, PPA, objectifs, emplois du temps, historique | ✅ | Phases 3 / 3b. |
| 4.4 | Comptes spécialistes, accès aux seuls enfants attribués | ✅ | Équipe de suivi. |
| 4.4 | Point de séance structuré (objectifs, activités, participation, progrès, difficultés, recommandations, objectifs suivants) | ✅ | **5b** : champs structurés du compte rendu de séance. |
| 4.4 | Brouillon → soumission pour validation → transmission | ✅ | **5b** : circuit avec relecteur distinct de l'auteur (`clinical.review`). |
| 4.4 | Pièces jointes à un compte rendu | ❌ | Différé (documents de l'enfant existent déjà). |
| 4.4 | Historique par enfant, date, spécialiste, discipline | 🟡 | Chronologie par enfant ✅ ; filtres spécialiste/discipline à compléter. |
| 4.4 | Synthèses et bilans périodiques | ✅ | **5b** : synthèse mensuelle/trimestrielle/annuelle par enfant (faits agrégés + bilan rédigé par un professionnel). |
| 4.5 | Compte parent, accès limité à ses enfants | ✅ | Phase 5. |
| 4.5 | Consultation comptes rendus, calendriers, bilans communiqués | ✅ | Phase 5. |
| 4.5 | Réponse aux observations, partage de l'évolution à domicile, signalements | ✅ | **5b**. |
| 4.5 | Confirmation de lecture | ✅ | **5b**. |
| 4.5 | Messagerie parent ↔ interlocuteurs ; téléchargement de documents | ✅ | Phase 5. |
| 4.5 | Notification au spécialiste quand le parent répond ; au parent quand un compte rendu est publié | ✅ | Parent ✅ (Phase 5) ; spécialiste **5b**. |
| 4.6 | Départements : direction, administration, comptabilité, rééducation | ✅/🟡 | Pas de notion de « département » en base : droits par rôle et antenne (voir §3). |
| 4.6/4.8 | Formation AESH | ✅ | **7b** : vagues, candidats, cours, présences, évaluations, stages/soutenances, résultats validés, attestations, paiements. Différé : fichiers hébergés, jury, rattrapage, indicateurs de direction. |
| 4.6 | Soutien scolaire (classes, présences, résultats, bulletins) | ✅ | Phase 3b (classes) + **7c** (ateliers de soutien, objectifs individuels, vue parent). |
| 4.6/4.7 | Internat : admissions et sorties, suivi quotidien (repas, sommeil, activités), transmissions, incidents, santé, appel du soir, rapport aux parents | ✅ **Phase 7a** | Santé : `boarding.health` + lecture journalisée, jamais visible des parents (contrainte SQL). **Reste** : présence du personnel d'internat, planning d'activités dédié, facturation de l'internat (à faire via le catalogue), indicateurs structurés repas/sommeil (texte libre en v1). |
| 4.6 | Loisirs et attractions : activités, événements et inscriptions | ✅ | **7d** (événements, inscriptions, autorisation parentale, appel, vue parent). Tarif et brouillon de facture, inscription par les parents (Q29). |
| 4.6 | Interventions scolaires : établissements partenaires, missions et rapports | ✅ | **7e** (partenaires, missions, intervenants, rapports relus par un autre). Partage externe différé (Q30). |
| 4.6 | Coaching parental | ✅ | **7f** (accompagnement de familles, notes partagées sur acte motivé, formations parentales avec inscription portail). Visioconférence et facturation différées (Q31). |
| 4.9 | Facturation, paiements, reçus, impayés, dépenses, rémunérations, rapports | ✅ | Phase 4. Paiement en ligne : différé (B4). |
| 4.10 | Notifications internes (CR publié, réponse parentale, document à valider, paiement…) | 🟡 | **5b** : CR soumis/validé/renvoyé, réponse parentale. Séance programmée, réunion, paiement : à compléter. |
| 4.10 | E-mail ✅ ; SMS/WhatsApp | 🟡 | SMS/WhatsApp ❌ (budget, B4). |
| 4.10 | Historique et paramètres de réception par utilisateur | ✅ | **5b** (historique + préférence e-mail). |
| 4.11 | Adresses professionnelles @cespsy.com | ⏸ | Boîtes à créer chez l'hébergeur (cPanel) — hors application. À cadrer (B5). |
| 5 | Tableau de bord de direction avec filtres semaine/mois/trimestre/année | ✅ | **5b** pour enfants, séances, comptes rendus, parents, personnel, finances. Départements AESH/internat : « module non installé ». |

## 2. Profils (§6)

| Profil | État |
|---|---|
| Directeur général | ✅ |
| Assistant de direction | ✅ **5b** : rôle créé, droits minimaux (à étendre par la direction). |
| Responsable de centre | ✅ (directeur d'antenne) |
| Responsable de département | ✅ **5b** : rôle relecteur (`clinical.review`). |
| Secrétaire, Comptable | ✅ |
| Spécialiste | ✅ (psychologue, orthophoniste, psychomotricien, ergothérapeute, kinésithérapeute, éducateur) ; nutrition et neurologue consultant : rôles à ajouter à la demande. |
| AESH | ❌ (accès aux enfants : différé ; le module couvre la formation) |
| Parent ou tuteur | ✅ |
| Administrateur informatique : pas d'accès systématique aux contenus confidentiels | ✅ | Le rôle `administrateur` n'a aucun droit clinique ; vérifié par test de moindre privilège. |

## 3. Sécurité et protection des données (§7)

| Exigence | État |
|---|---|
| Authentification sécurisée, renforcée pour comptes sensibles | ✅ (MFA TOTP ; non obligatoire pour le suivi, décision de la direction) |
| Moindre privilège | ✅ |
| Chiffrement des communications | ⏸ HTTPS à l'hébergement ; HSTS présent |
| Protection des données stockées | ✅ chiffrement applicatif (clinique, documents, messages) |
| Sauvegardes automatiques chiffrées hors site, test de restauration | 🟡 **Phase 6** : sauvegarde chiffrée + restauration testée en développement ✅ ; copie hors site = procédure humaine (Q24) ; test sur l'hébergement réel à faire |
| Journalisation connexions / consultations / modifications | ✅ |
| Gestion d'incident, reprise après sinistre | ❌ **Phase 6** (documents) |
| Consentement, conservation, archivage | 🟡 règles de conservation à décider (Q2/Q3) |
| ARTCI, hébergement | ⏸ décision juridique en cours |

## 4. Technique, coûts, livrables (§8, §9, §13, §14)

| Exigence | État |
|---|---|
| Technologies « à étudier » : Laravel/Django, PostgreSQL | **Écart assumé** : PHP natif + MariaDB (contrainte d'hébergement mutualisé cPanel/Likuid, dépendances minimales, aucune licence). À justifier dans le dossier technique (**Phase 6**). |
| Code source intégral remis, historique Git | ✅ dépôt |
| Aucune licence payante, composants déclarés | ✅ inventaire dans `reversibility-licences-tco.md` |
| Export documenté de la base | 🟡 schéma documenté ; procédure d'export **Phase 6** |
| Documentation (manuel utilisateur, technique, reprise) | ✅ technique, exploitation (`operations-runbook.md`), incident, guides par profil (`user-guides.md`), réversibilité ; relecture par les utilisateurs pilotes à faire |
| Coût total de possession 5 ans, devis | 🟡 trame prête dans `reversibility-licences-tco.md` §3 ; montants à renseigner (devis) |
| Messagerie professionnelle : limites, délivrabilité, sauvegardes, coûts | ⏸ |
| Évolutivité | ✅ architecture modulaire |
| Formation des administrateurs et utilisateurs | ⏸ **Phase 6** |

## 5. Critères de recette (§11) — état courant

| # | Critère | État |
|---|---|---|
| 1 | Dossier enfant + identifiant unique | ✅ |
| 2 | Création des comptes, permissions | ✅ |
| 3 | Saisie d'un point de séance par un spécialiste | ✅ (5b : champs structurés) |
| 4 | Validation/contrôle selon le circuit | ✅ 5b |
| 5 | Publication au parent autorisé | ✅ |
| 6 | Réponse du parent + notification au spécialiste | ✅ 5b |
| 7 | Échange conservé dans l'historique du dossier | ✅ 5b |
| 8 | Synthèse ou bilan | ✅ 5b |
| 9 | Indicateurs de la direction | ✅ 5b (hors départements non installés) |
| 10 | E-mails et notifications | 🟡 notifications ✅ ; boîtes @cespsy.com ⏸ ; SMTP à fournir |
| 11 | Sauvegarde et restauration testées | 🟡 testées (automatisé + réel en développement) ; à rejouer sur l'hébergement réel |
| 12 | Téléphone / tablette / ordinateur | ✅ responsive, vérifié par navigateur ; à rejouer en recette |

## 6. Décisions que ce cahier tranche ou ouvre
- **B5 (domaine)** : `cespsy.com` ; adresse expéditrice à créer (ex. `ne-pas-repondre@cespsy.com`).
- **Priorités de la direction (§15)** : dossiers enfants, point de séance + réponse des parents, tableau de bord de direction, départements. Les autres modules « par étapes, selon budget ».
- **Ouvert** : qui est exactement « responsable de département » (aujourd'hui : rôle relecteur par antenne) ; liste des départements à représenter dans le tableau de bord ; modules fonctionnels du cahier des charges réalisés (SMS non retenu ; WhatsApp : 7h, en attente du compte prestataire, Q33).

> **Phase 7a bis (internat)** : facturation (forfait mensuel et jours de présence), rapports aux parents rédigés par les éducateurs et relus par responsables/directeur, présence du personnel d'internat et planning d'activités sont couverts. Reste ouvert : durée de conservation du suivi quotidien.
