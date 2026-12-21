# Guides d'utilisation par profil — EDUCARE CI

Version Phase 6 (données fictives de recette). Les écrans visibles dépendent des droits de chacun : si un menu manque, c'est normal.

## Pour tous
- **Connexion** : adresse e-mail + mot de passe (12 caractères minimum). À la première connexion, changer le mot de passe. La double authentification (application d'authentification) est recommandée ; elle peut être exigée par la direction.
- **Verrouillage** : après plusieurs échecs, le compte est temporairement bloqué. Mot de passe oublié : lien « Mot de passe oublié » (e-mail).
- **Notifications** (bouton en haut) : historique, et réglage « recevoir aussi par e-mail ».
- **Confidentialité** : ne jamais partager son compte ; se déconnecter sur un poste partagé. Tout accès à un dossier d'enfant est journalisé.

## Direction (directeur général, directeur d'antenne)
- **Tableau de bord** `/direction` : effectifs, séances, comptes rendus, échanges avec les parents ; périodes semaine/mois/trimestre/année ; les finances n'apparaissent que si votre rôle y donne droit.
- **À relire** : comptes rendus soumis par les spécialistes. Valider, ou renvoyer **avec un motif**. On ne relit jamais son propre compte rendu.
- **Accès exceptionnels** (« bris de glace ») : revoir chaque accès d'urgence et son motif.
- **Administration** : utilisateurs, rôles, antennes, années scolaires, salles, services, groupes ; journal d'audit.

## Secrétariat et admission
- **Enfants** : créer une fiche (identité, responsables légaux, contacts d'urgence, documents). Le système signale les doublons probables.
- **Responsables** : indiquer l'autorité parentale et les droits de chaque responsable (ce qu'il peut voir). **Inviter au portail** : le parent reçoit un lien valable 72 h.
- **Transferts d'antenne** : demandés par une antenne, validés par une autre personne (quatre yeux).
- **Rendez-vous, congés, présences** : menus dédiés.

## Spécialistes et personnel de suivi
- **Mes enfants** (menu Suivi) : seuls les enfants de **votre équipe de suivi**. Un autre enfant demande un accès exceptionnel motivé (journalisé, revu par la direction).
- **Séance** : planifier, puis « terminer » en notant les présences. Rédiger le **compte rendu** (objectifs, activités, participation, progrès, difficultés, recommandations, objectifs suivants), l'enregistrer en brouillon, puis **Soumettre à la relecture**.
- **Après validation** : vous pouvez **partager aux parents** (acte distinct, avec motif, jamais pour le médical). Les réponses des parents vous sont notifiées et apparaissent dans le dossier.
- **Synthèse périodique** d'un enfant : bouton « Synthèse » ; elle rassemble des faits (séances, présences, écrits validés). Elle ne contient **aucun diagnostic automatique** ; le bilan est rédigé par le professionnel.
- **Notes privées** : visibles de vous seul. **Médical** : accès sur motif.

## Internat
- **Direction d'antenne** : *Internat → Admettre un enfant* (recherche par nom ou matricule, enfant inscrit uniquement) ; clôture d'une admission avec motif. Un enfant admis à l'internat ne peut pas être transféré avant sa sortie.
- **Surveillants** : saisir le suivi (repas, sommeil, activité, transmission, incident) ; cocher « partagé aux parents » seulement pour le suivi courant. Une entrée ne se modifie pas : on ajoute une entrée *rectificative*. **Appel du soir** : une ligne par enfant (présent, absent, en permission), correction possible jusqu'à 7 jours.
- **Infirmier** : seul à voir et saisir les entrées de **santé** (chaque lecture est journalisée) ; jamais visibles des parents.
- **Direction** : partager ou retirer un incident/une transmission aux parents, avec un motif. Les incidents vous notifient.
- **Parents** : bouton *Internat* : informations partagées et présences de nuit.

- **Éducateurs** : depuis la fiche d'une admission, *Rédiger un rapport pour la famille* (brouillon → *Soumettre à relecture*). **Responsables / direction** : *Internat → Rapports* : *Valider* ou *Renvoyer* (motif obligatoire), puis *Publier aux parents* (motif obligatoire, retrait possible). On ne relit jamais son propre rapport.
- **Direction** : *Internat → Personnel* (planning jour/nuit sur 14 jours, pointage présent/absent, jamais sur un poste futur) et *Internat → Activités* (planification sans donnée d'enfant).
- **Comptabilité** : *Internat → Facturation* : choisir mode (forfait ou jours de présence), service « Internat » du catalogue et payeur par admission ; *Générer* crée des brouillons de facture sans doublon. Les jours de présence se facturent après la fin du mois.

## Comptabilité et caisse
- **Factures** et avoirs, **encaissements** et reçus (espèces, virement, chèque ; le Mobile Money n'est jamais marqué confirmé sans prestataire).
- **Dépenses** : saisie → approbation par une autre personne → décaissement. **Clôture de caisse** : comptage à l'aveugle, l'écart est ensuite révélé.
- **Comptabilité** : écritures validées immuables (on contrepasse, on ne modifie pas) ; l'équilibre débit/crédit est vérifié chaque nuit. Le plan comptable est **simplifié** et à faire valider par un expert-comptable avant clôture.
- **Paie** : préparation → validation par un autre → paiement (sans barème fiscal automatique à ce stade).

## Parents (portail)
- **Activation** : cliquer sur le lien reçu par e-mail, choisir un mot de passe. Vous ne voyez que **vos** enfants et ce que l'établissement vous autorise.
- **Consulter** : présences, rendez-vous, comptes rendus **partagés**, bulletins publiés, documents, factures et reçus.
- **Répondre** à un compte rendu : « J'ai lu », réponse, évolution à domicile ou signalement ; votre message est transmis au professionnel. Un autre parent du même enfant ne voit pas vos réponses.
- **Messages et demandes** : au secrétariat ou à un service (rendez-vous, attestation, changement de coordonnées, absence).
- **Application** : « Ajouter à l'écran d'accueil » ; rien n'est stocké sur le téléphone.

## Administrateur technique
Voir `operations-runbook.md` (crons, sauvegardes, restauration, mises à jour) et `incident-response.md`. Il n'a **aucun accès aux contenus cliniques** par défaut.

## Formation AESH
- **Secrétariat / direction** : *Formation AESH → Candidats* (saisie), puis dans une vague *Ajouter la candidature* ; sur la fiche : *Admettre* ou *Refuser* (motif obligatoire). Cours, séances (sans chevauchement), supports (liens https).
- **Formateur** : appel d'une séance du jour ou passée ; création des évaluations et saisie des notes (virgule ou point, 2 décimales) ; suivi de stage (note, rapport, soutenance) ; *Calculer et proposer le résultat*.
- **Direction** : *Valider le résultat* (jamais celui qu'on a proposé), puis *Délivrer l'attestation* (impression par le navigateur) ; révocation motivée possible.
- **Comptabilité** : sur la fiche d'un apprenant admis, *Créer le brouillon de facture* (service du catalogue « Formation ») ; le suivi des paiements passe par les factures.

## Soutien scolaire
- **Direction / responsable pédagogique** : *Soutien → Nouvel atelier* (antenne, année, matière, places), ajouter les intervenants et les enfants inscrits ; *Clore l'atelier* fait sortir tous les enfants.
- **Intervenant (enseignant)** : ne voit que ses ateliers ; planifie une séance, fait l'appel (jour même ou passé), ajoute des objectifs individuels et met à jour leur statut.
- **Partage aux parents** (direction / responsable pédagogique) : bouton *Partager aux parents* avec motif obligatoire ; les parents voient alors l'objectif et les présences dans *Soutien scolaire*.

## Loisirs
- **Direction / responsable pédagogique** : *Loisirs → Nouvel événement* (antenne, type, date, horaires, places) ; sur la fiche, ajouter les encadrants, inscrire les enfants de l'antenne et **consigner l'autorisation parentale** (choisir le responsable avec autorité parentale, *Obtenue* ou *Refusée*). Les parents sont prévenus à l'inscription et à l'annulation.
- **Comptable** : *Loisirs* (lecture) → fiche d'un événement payant → choisir payeur et service (catégorie Activité) → *Facturer* : crée un brouillon, à émettre ensuite dans Facturation. Une inscription facturée ne s'annule plus (avoir).
- **Encadrant** : voit seulement ses événements ; le jour J, *Enregistrer l'appel* (présent / absent). Un enfant sans autorisation obtenue ne peut pas être déclaré présent si l'événement l'exige.
- **Parents** : bouton *Loisirs* de l'espace parent — événements auxquels leur enfant est inscrit, statut d'autorisation, présence ; liste des événements ouverts avec *Inscrire mon enfant* (vaut autorisation parentale) et *Annuler l'inscription* tant que l'événement n'a pas eu lieu et n'est pas facturé.

## Interventions scolaires
- **Direction / responsable pédagogique** : *Écoles* → ajouter un établissement partenaire, puis *Nouvelle mission* (établissement, intitulé, date, horaires, objectif sans nom d'enfant) ; sur la fiche, affecter les intervenants et indiquer les enfants concernés. *Annuler la mission* tant qu'elle est planifiée.
- **Intervenant** (éducateur, enseignant, psychologue, orthophoniste…) : voit uniquement ses missions ; après la mission, *Marquer comme réalisée*, rédiger le rapport (brouillon modifiable), puis *Soumettre à relecture*.
- **Partage aux parents** (direction / responsable pédagogique) : sur un rapport *validé* avec enfants concernés, *Partager aux parents* avec un motif ; les parents voient le déroulement et les suites à donner (jamais les observations) ; *Retirer aux parents* à tout moment.
- **Relecteur** (direction, responsable de département) : ouvre la mission, *Valider* ou *Renvoyer* avec un motif ; on ne valide jamais son propre rapport.

## Coaching parental
- **Direction / responsable pédagogique** : menu *Coaching* → *Ouvrir un accompagnement* (enfant, coach, objectif sans diagnostic) ; changer de coach ; clore. Créer une *formation parentale* (date, horaires, places, formateur, tarif facultatif — vide = gratuit —, lien de connexion facultatif en https) et inscrire des responsables.
- **Coach** : voit uniquement ses dossiers ; ajoute des notes (entretien, appel, visite). Pour un rendez-vous, utiliser le module Rendez-vous.
- **Partage aux parents** (direction / responsable pédagogique) : *Partager aux parents* avec un motif ; le parent est prévenu sans contenu. Retrait possible.
- **Parent** : bouton *Coaching parental* du portail : notes partagées, formations ouvertes, inscription/annulation (autorité parentale requise).
- **Comptable** : sur une formation payante, *Facturer* crée un brouillon de facture par inscription (payeur et service Activité) ; l'émission reste manuelle.

## Site public
- **Rédacteur** (assistant de direction, direction d'antenne) : menu *Site public* → *Nouveau brouillon* (page ou actualité, texte brut). Seul l'auteur modifie son brouillon.
- **Créer une page** (droit de rédaction) : *Site public* → *Pages* → titre, photo de bandeau, phrase d'introduction. Rédigez ensuite le texte comme brouillon pour cette page ; une autre personne le publie. Mise en forme : `## Titre`, `### Sous-titre`, `- liste`, `1. liste numérotée`, ligne vide = paragraphe, `[texte](/site/pages/adresse)` pour un lien interne. Aucun lien externe ni image dans le texte.
- **Menu** (direction générale, droit *gérer le site*) : *Site public* → *Menu* : ajouter une page ou une destination, créer une rubrique déroulante, monter/descendre, masquer, supprimer. Une page non publiée n'apparaît pas dans le menu public.
- **Publicateur** (direction générale) : ouvre le brouillon d'un autre, coche *aucune donnée d'enfant*, *Publier*. *Retirer du site* l'archive ; *Créer une nouvelle version* pour modifier un contenu publié.
- **Direction générale** : *Réglages* — mettre le site en ligne (au moins une page publiée), choisir les antennes affichées, durée de conservation des demandes.
- **Traitement des demandes** : *Demandes reçues* — ouvrir, recontacter la famille, passer en *En cours*, *Traitée* ou *Rejetée*. Aucun dossier enfant n'est créé automatiquement.

## WhatsApp
- **Parent** : bouton *WhatsApp* de l'espace parent → saisir son numéro (format international), recevoir un code par WhatsApp, le saisir. Le message reçu est une simple alerte sans information sur l'enfant. Se désabonner : *Désactiver WhatsApp* ou répondre **STOP**.
- **Direction** : menu *WhatsApp* → messages des 30 derniers jours (acceptés, remis, lus, échecs) et liste des abonnés (numéro masqué) ; *Retirer* un abonné sur sa demande.
- *Acceptée* veut seulement dire que WhatsApp a reçu le message ; *remise* et *lue* sont confirmées par WhatsApp.

**Site public — publication par l'auteur** : tant que le réglage « quatre yeux » est désactivé (*Site public* → *Réglages*), la personne qui rédige peut aussi publier, après avoir confirmé qu'aucune donnée d'enfant n'apparaît. Activez le réglage dès qu'une seconde personne est habilitée.

**Images** : *Site public* → *Images* → choisir le fichier (JPEG, PNG ou WebP), donner un nom et une description, cocher la confirmation des droits. Elle sert ensuite de photo de bandeau (liste « Images téléversées » dans la page) ou d'illustration : copiez la ligne `![description](/site/media/…)` indiquée et collez-la **seule sur sa ligne** dans le texte. Une image utilisée ne peut pas être retirée. N'importez jamais une photo où un enfant est identifiable sans autorisation écrite de ses responsables légaux.
