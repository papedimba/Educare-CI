<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Uuid;

/**
 * Données de base idempotentes : établissement, antenne siège (nom à confirmer), permissions, rôles système.
 * Les permissions des rôles sont posées UNIQUEMENT à la création du rôle (les réglages ultérieurs de la
 * direction ne sont jamais écrasés) ; seul « super_admin » est resynchronisé (il a toujours toutes les permissions).
 * Aucune donnée d'enfant ici.
 */
final class BaseSeeder
{
    public const PERMISSIONS = [
        'dashboard.view' => ['Voir le tableau de bord', 0],
        'admin.antennes.view' => ['Voir les antennes', 0],
        'admin.antennes.create' => ['Créer une antenne', 0],
        'admin.antennes.update' => ['Modifier une antenne', 0],
        'admin.users.view' => ['Voir les utilisateurs', 0],
        'admin.users.create' => ['Créer un utilisateur', 0],
        'admin.users.update' => ['Modifier un utilisateur', 0],
        'admin.roles.view' => ['Voir les rôles', 0],
        'admin.roles.create' => ['Créer un rôle', 0],
        'admin.roles.update' => ['Modifier les permissions d\'un rôle', 1],
        'admin.reference.view' => ['Voir années, salles, services, groupes', 0],
        'admin.reference.create' => ['Créer années, salles, services, groupes', 0],
        'admin.reference.update' => ['Modifier années, salles, services, groupes', 0],
        'audit.logs.view' => ['Consulter le journal d\'audit', 1],
        // Phase 2 — enfants (données administratives uniquement ; le clinique arrive en Phase 3)
        'children.view' => ['Voir les enfants (dossier administratif)', 0],
        'children.create' => ['Créer une préinscription / un enfant', 0],
        'children.update' => ['Modifier l\'identité d\'un enfant', 0],
        'children.admit' => ['Décider admission, statut et inscription', 0],
        'children.transfer.request' => ['Demander le transfert d\'un enfant vers une autre antenne', 0],
        'children.transfer.approve' => ['Approuver l\'arrivée d\'un enfant dans son antenne', 0],
        'children.guardians.view' => ['Voir les responsables légaux et contacts d\'urgence', 0],
        'children.guardians.update' => ['Gérer responsables légaux, droits et contacts d\'urgence', 0],
        'children.documents.view' => ['Consulter/télécharger les documents administratifs', 1],
        'children.documents.create' => ['Téléverser un document administratif', 0],
        'children.documents.delete' => ['Supprimer un document administratif', 0],
        // Phase 3 — accompagnement (dossier clinique : accès = permission + périmètre + équipe de suivi)
        'clinical.view' => ['Accéder au dossier de suivi (observations, comportement) des enfants de son équipe', 1],
        'clinical.assess' => ['Lire/écrire évaluations, bilans et comptes rendus de séance', 1],
        'clinical.create' => ['Rédiger des notes de suivi (brouillon, validation, addendum)', 0],
        'clinical.share' => ['Partager un de ses écrits au portail parent (acte journalisé)', 1],
        'clinical.supervise' => ['Supervision : lire le dossier de suivi de toute l\'antenne (lecture journalisée)', 1],
        'clinical.medical.view' => ['Consulter les données médicales (motif obligatoire, journalisé)', 1],
        'clinical.medical.write' => ['Saisir des données médicales', 1],
        'clinical.breakglass' => ['Accès exceptionnel motivé (bris de glace)', 1],
        'clinical.breakglass.review' => ['Relire les accès exceptionnels', 1],
        'careteam.manage' => ['Gérer l\'équipe de prise en charge d\'un enfant', 1],
        'ppa.create' => ['Rédiger un projet personnalisé (PPA)', 0],
        'ppa.validate' => ['Valider/activer un PPA', 1],
        'sessions.view' => ['Voir le planning des séances', 0],
        'sessions.schedule' => ['Planifier ses propres séances', 0],
        'sessions.manage' => ['Planifier/annuler les séances de tout professionnel de son périmètre', 0],
        'attendance.view' => ['Voir les présences scolaires', 0],
        'attendance.take' => ['Faire l\'appel', 0],
        'attendance.manage_all' => ['Faire l\'appel pour toute classe du périmètre', 0],
        // Phase 3b — modèles d'évaluation, scolaire, rendez-vous, congés
        'assessment.templates.manage' => ['Créer/versionner les modèles d\'évaluation', 0],
        'timetable.view' => ['Voir les emplois du temps', 0],
        'timetable.manage' => ['Gérer emplois du temps et affectation du personnel aux classes', 0],
        'school.view' => ['Voir notes et bulletins de ses classes/groupes', 1],
        'school.read_all' => ['Voir notes et bulletins de toutes les classes du périmètre', 1],
        'school.grade' => ['Saisir notes et appréciations de ses classes/groupes', 0],
        'school.grade_all' => ['Saisir notes et appréciations de toute classe du périmètre', 0],
        'school.report.validate' => ['Valider un bulletin', 1],
        'school.report.publish' => ['Publier un bulletin validé aux parents (acte journalisé)', 1],
        'appointments.view' => ['Voir ses rendez-vous', 0],
        'appointments.manage' => ['Planifier/annuler les rendez-vous du périmètre', 0],
        'leaves.request' => ['Demander un congé / une absence', 0],
        'leaves.manage' => ['Décider les congés et organiser les remplacements', 0],
        // Phase 4a — finance et comptabilité
        'billing.view' => ['Voir factures, avoirs et payeurs', 1],
        'billing.manage' => ['Créer et émettre des factures, gérer les payeurs', 1],
        'billing.credit' => ['Émettre des avoirs', 1],
        'catalog.manage' => ['Gérer catalogue de services et tarifs', 1],
        'payments.view' => ['Voir les encaissements', 1],
        'payments.receive' => ['Enregistrer et affecter des encaissements', 1],
        'payments.refund.request' => ['Demander un remboursement', 1],
        'payments.refund.approve' => ['Approuver un remboursement (jamais le sien)', 1],
        'treasury.manage' => ['Gérer les comptes financiers (caisse, banque, Mobile Money)', 1],
        'acct.view' => ['Consulter écritures, grand livre et balance', 1],
        'acct.post_manual' => ['Saisir des écritures manuelles (OD)', 1],
        'acct.reverse' => ['Contrepasser une écriture manuelle', 1],
        'acct.manage' => ['Gérer exercices et plan comptable', 1],
        'acct.close' => ['Clôturer une période comptable', 1],
        'suppliers.manage' => ['Gérer les fournisseurs', 1],
        'expenses.view' => ['Voir les dépenses', 1],
        'expenses.create' => ['Saisir une dépense (facture fournisseur)', 1],
        'expenses.approve' => ['Approuver une dépense (jamais la sienne)', 1],
        'expenses.pay' => ['Décaisser une dépense approuvée', 1],
        'treasury.transfer' => ['Transférer entre comptes financiers', 1],
        'cash.close' => ['Clôturer la caisse (comptage)', 1],
        'reports.finance' => ['Consulter et exporter les rapports financiers', 1],
        'hr.view' => ['Voir les contrats et salaires du personnel', 1],
        'hr.manage' => ['Gérer les contrats du personnel', 1],
        'payroll.prepare' => ['Préparer la paie', 1],
        'payroll.validate' => ['Valider la paie (jamais celle qu\'on a préparée)', 1],
        'payroll.pay' => ['Payer les salaires', 1],
        'subscriptions.view' => ['Voir les abonnements transport et restauration', 1],
        'subscriptions.transport' => ['Gérer les abonnements transport', 1],
        'subscriptions.catering' => ['Gérer les abonnements restauration', 1],
        'clinical.review' => ['Relire, valider ou renvoyer les comptes rendus de séance des autres (jamais les siens)', 1],
        'dashboard.direction' => ['Tableau de bord de direction (indicateurs d\'activité de son périmètre)', 1],
        'boarding.view' => ['Voir l\'internat de son périmètre (admissions, suivi quotidien hors santé, présences de nuit)', 1],
        'boarding.manage' => ['Admettre à l\'internat et clôturer une admission', 1],
        'boarding.log' => ['Saisir le suivi quotidien et l\'appel du soir', 1],
        'boarding.health' => ['Lire et saisir les entrées de santé de l\'internat (accès journalisé)', 1],
        'boarding.share' => ['Partager ou retirer un suivi d\'internat aux parents (acte motivé)', 1],
        'boarding.report' => ['Rédiger les rapports d\'internat destinés aux parents (relus par un autre)', 1],
        'boarding.review' => ['Relire, valider, renvoyer et publier les rapports d\'internat (jamais les siens)', 1],
        'support.view' => ['Voir les ateliers de soutien scolaire dont on est intervenant (tout le périmètre avec support.manage)', 1],
        'support.manage' => ['Gérer ateliers, membres, intervenants et séances de soutien scolaire', 1],
        'support.teach' => ['Intervenant : appel, objectifs individuels et suivi dans ses ateliers', 1],
        'support.share' => ['Partager ou retirer un objectif de soutien aux parents (acte motivé)', 1],
        'leisure.view' => ['Voir les événements de loisirs dont on est encadrant (tout le périmètre avec leisure.manage)', 1],
        'leisure.manage' => ['Gérer événements, encadrants, inscriptions et autorisations parentales de loisirs', 1],
        'leisure.animate' => ['Encadrant : appel de ses événements de loisirs', 1],
        'intervention.view' => ['Voir les interventions scolaires dont on est intervenant (tout le périmètre avec intervention.manage)', 1],
        'intervention.manage' => ['Gérer établissements partenaires, missions, intervenants et enfants concernés', 1],
        'intervention.report' => ['Intervenant : clôturer une mission et rédiger son rapport', 1],
        'intervention.validate' => ['Relire, valider ou renvoyer un rapport de mission (jamais le sien)', 1],
        'intervention.share' => ['Partager ou retirer aux parents un rapport de mission validé (acte motivé)', 1],
        'coaching.view' => ['Voir les accompagnements dont on est coach et les formations parentales du périmètre (tout avec coaching.manage)', 1],
        'coaching.manage' => ['Gérer accompagnements (ouverture, coach), formations parentales et inscriptions des responsables', 1],
        'coaching.coach' => ['Coach : notes de suivi dans ses accompagnements, présences de ses formations', 1],
        'coaching.share' => ['Partager ou retirer une note de coaching aux parents (acte motivé)', 1],
        'site.edit' => ['Rédiger les contenus du site public (brouillons de pages et d\'actualités)', 1],
        'site.publish' => ['Publier ou archiver un contenu du site public (différent de son auteur)', 1],
        'site.requests' => ['Traiter les demandes reçues du site public (contact, préinscription, rendez-vous) de son périmètre', 1],
        'whatsapp.view' => ['Consulter l\'état du canal WhatsApp (compteurs, échecs, consentements masqués)', 1],
        'whatsapp.manage' => ['Retirer le consentement WhatsApp d\'un responsable (sur demande)', 1],
        'site.manage' => ['Activer le site public, choisir les antennes affichées, durée de conservation des demandes', 1],
        'aesh.view' => ['Voir la formation AESH de son périmètre (vagues, apprenants, résultats)', 1],
        'aesh.manage' => ['Gérer vagues, candidats, admissions, cours, séances et stages de la formation AESH', 1],
        'aesh.teach' => ['Formateur : présences, évaluations, notes et suivi de stage', 1],
        'aesh.validate' => ['Valider les résultats (jamais ceux qu\'on a proposés), délivrer et révoquer les attestations', 1],
        'boarding.staff' => ['Planifier et pointer le personnel d\'internat', 1],
        'portal.invite' => ['Inviter un responsable légal au portail parents', 1],
        'portal.requests.handle' => ['Traiter les demandes des parents', 1],
        'portal.messages.staff' => ['Répondre à la messagerie des parents', 1],
    ];

    private const BASIC = ['dashboard.view'];

    private const STAFF_PLAIN = ['appointments.view', 'leaves.request'];

    private const THERAPIST = [
        'clinical.view', 'clinical.assess', 'clinical.create', 'clinical.share', 'clinical.breakglass',
        'ppa.create', 'ppa.validate', 'sessions.view', 'sessions.schedule', 'attendance.view',
    ];

    /** code => [libellé, type, requires_mfa] */
    public static function roles(): array
    {
        return [
            'super_admin' => ['Super administrateur', 'STAFF', 1],
            'directeur_general' => ['Directeur général', 'STAFF', 1],
            'directeur_antenne' => ['Directeur d\'antenne', 'STAFF', 1],
            'administrateur' => ['Administrateur', 'STAFF', 0],
            'secretaire' => ['Secrétaire', 'STAFF', 0],
            'responsable_pedagogique' => ['Responsable pédagogique', 'STAFF', 0],
            'enseignant' => ['Enseignant', 'STAFF', 0],
            'educateur_specialise' => ['Éducateur spécialisé', 'STAFF', 0],
            'psychologue' => ['Psychologue', 'STAFF', 1],
            'orthophoniste' => ['Orthophoniste', 'STAFF', 0],
            'psychomotricien' => ['Psychomotricien', 'STAFF', 0],
            'ergotherapeute' => ['Ergothérapeute', 'STAFF', 0],
            'kinesitherapeute' => ['Kinésithérapeute', 'STAFF', 0],
            'infirmier' => ['Personnel infirmier', 'STAFF', 1],
            'comptable' => ['Comptable', 'STAFF', 1],
            'caissier' => ['Caissier', 'STAFF', 1],
            'surveillant_internat' => ['Surveillant d\'internat', 'STAFF', 0],
            'formateur_aesh' => ['Formateur AESH', 'STAFF', 0],
            'responsable_transport' => ['Responsable transport', 'STAFF', 0],
            'responsable_restauration' => ['Responsable restauration', 'STAFF', 0],
            'responsable_departement' => ['Responsable de département', 'STAFF', 0],
            'assistant_direction' => ['Assistant de direction', 'STAFF', 0],
            'parent' => ['Parent', 'GUARDIAN', 0],
            'responsable_legal' => ['Responsable légal', 'GUARDIAN', 0],
        ];
    }

    private const CHILDREN_ADMIN = [
        'children.view', 'children.create', 'children.update', 'children.guardians.view', 'children.guardians.update',
        'children.documents.view', 'children.documents.create',
    ];

    /**
     * Attributions de permissions par version. Chaque version n'est appliquée qu'UNE fois par base :
     * les réglages ultérieurs de la direction (retraits/ajouts) ne sont jamais écrasés.
     * Principe du moindre privilège : les rôles cliniques/éducatifs n'ont PAS encore accès aux enfants
     * (ils l'auront en Phase 3, limités à leur équipe de prise en charge).
     *
     * @return array<int,array<string,list<string>>>
     */
    public static function grants(): array
    {
        return [
            1 => [
                'directeur_general' => ['dashboard.view', 'admin.antennes.view', 'admin.users.view', 'admin.reference.view', 'audit.logs.view'],
                'directeur_antenne' => [
                    'dashboard.view', 'admin.antennes.view', 'admin.antennes.update', 'admin.users.view', 'admin.users.create', 'admin.users.update',
                    'admin.reference.view', 'admin.reference.create', 'admin.reference.update', 'audit.logs.view',
                ],
                'administrateur' => ['dashboard.view', 'admin.antennes.view', 'admin.users.view', 'admin.users.create', 'admin.users.update', 'admin.reference.view', 'admin.reference.create', 'admin.reference.update'],
                'secretaire' => self::BASIC, 'responsable_pedagogique' => self::BASIC, 'enseignant' => self::BASIC,
                'educateur_specialise' => self::BASIC, 'psychologue' => self::BASIC, 'orthophoniste' => self::BASIC,
                'psychomotricien' => self::BASIC, 'ergotherapeute' => self::BASIC, 'kinesitherapeute' => self::BASIC,
                'infirmier' => self::BASIC, 'comptable' => self::BASIC, 'caissier' => self::BASIC,
                'responsable_transport' => self::BASIC, 'responsable_restauration' => self::BASIC,
            ],
            2 => [
                'directeur_general' => ['children.view', 'children.guardians.view', 'children.documents.view', 'children.transfer.approve'],
                'directeur_antenne' => [
                    ...self::CHILDREN_ADMIN, 'children.admit', 'children.transfer.request', 'children.transfer.approve', 'children.documents.delete',
                ],
                'administrateur' => [...self::CHILDREN_ADMIN, 'children.transfer.request'],
                'secretaire' => self::CHILDREN_ADMIN,
                'responsable_pedagogique' => ['children.view'],
            ],
            // Phase 3 : le personnel de suivi n'accède qu'aux enfants de SON équipe (vérifié côté serveur, pas par la permission seule).
            3 => [
                'directeur_general' => ['clinical.supervise', 'clinical.medical.view', 'sessions.view', 'attendance.view'],
                'directeur_antenne' => [
                    'clinical.supervise', 'clinical.breakglass.review', 'careteam.manage', 'sessions.view', 'sessions.manage',
                    'attendance.view', 'attendance.take', 'attendance.manage_all',
                ],
                'administrateur' => ['sessions.view', 'sessions.manage', 'attendance.view', 'attendance.take', 'attendance.manage_all'],
                'secretaire' => ['sessions.view', 'sessions.manage', 'attendance.view', 'attendance.take', 'attendance.manage_all'],
                'responsable_pedagogique' => [
                    'clinical.view', 'clinical.assess', 'clinical.create', 'clinical.share', 'careteam.manage', 'ppa.create', 'ppa.validate',
                    'sessions.view', 'sessions.manage', 'attendance.view', 'attendance.take', 'attendance.manage_all',
                ],
                'enseignant' => ['clinical.view', 'clinical.create', 'sessions.view', 'attendance.view', 'attendance.take'],
                'educateur_specialise' => ['clinical.view', 'clinical.assess', 'clinical.create', 'ppa.create', 'sessions.view', 'sessions.schedule', 'attendance.view', 'attendance.take'],
                'psychologue' => [
                    'clinical.view', 'clinical.assess', 'clinical.create', 'clinical.share', 'clinical.medical.view', 'clinical.breakglass',
                    'ppa.create', 'ppa.validate', 'sessions.view', 'sessions.schedule', 'attendance.view',
                ],
                'orthophoniste' => self::THERAPIST, 'psychomotricien' => self::THERAPIST,
                'ergotherapeute' => self::THERAPIST, 'kinesitherapeute' => self::THERAPIST,
                'infirmier' => ['clinical.view', 'clinical.medical.view', 'clinical.medical.write', 'clinical.breakglass', 'sessions.view', 'attendance.view'],
            ],
            // Phase 3b. Notes/bulletins : lecture globale réservée à la direction pédagogique ; le secrétariat n'y accède pas.
            4 => [
                'directeur_general' => ['school.read_all', 'appointments.view', 'leaves.request', 'timetable.view'],
                'directeur_antenne' => [
                    'timetable.view', 'timetable.manage', 'school.read_all', 'school.grade_all', 'school.report.validate', 'school.report.publish',
                    'appointments.view', 'appointments.manage', 'leaves.request', 'leaves.manage',
                ],
                'administrateur' => ['timetable.view', 'timetable.manage', 'appointments.view', 'appointments.manage', 'leaves.request', 'leaves.manage'],
                'secretaire' => ['timetable.view', 'timetable.manage', 'appointments.view', 'appointments.manage', 'leaves.request'],
                'responsable_pedagogique' => [
                    'assessment.templates.manage', 'timetable.view', 'timetable.manage', 'school.read_all', 'school.grade_all', 'school.report.validate',
                    'school.report.publish', 'appointments.view', 'appointments.manage', 'leaves.request', 'leaves.manage',
                ],
                'enseignant' => ['timetable.view', 'school.view', 'school.grade', 'appointments.view', 'leaves.request'],
                'educateur_specialise' => ['timetable.view', 'school.view', 'appointments.view', 'leaves.request'],
                'psychologue' => ['assessment.templates.manage', 'appointments.view', 'leaves.request'],
                'orthophoniste' => self::STAFF_PLAIN, 'psychomotricien' => self::STAFF_PLAIN, 'ergotherapeute' => self::STAFF_PLAIN,
                'kinesitherapeute' => self::STAFF_PLAIN, 'infirmier' => self::STAFF_PLAIN,
                'comptable' => ['leaves.request'], 'caissier' => ['leaves.request'],
                'responsable_transport' => ['leaves.request'], 'responsable_restauration' => ['leaves.request'],
            ],
            // Phase 4a. Séparation des tâches : celui qui demande un remboursement ne l'approuve pas ; la clôture revient au DG.
            5 => [
                'comptable' => [
                    'billing.view', 'billing.manage', 'billing.credit', 'catalog.manage', 'payments.view', 'payments.receive', 'payments.refund.request',
                    'treasury.manage', 'acct.view', 'acct.post_manual', 'acct.reverse', 'acct.manage',
                ],
                'caissier' => ['billing.view', 'payments.view', 'payments.receive'],
                'directeur_antenne' => ['billing.view', 'payments.view', 'payments.refund.approve', 'acct.view'],
                'directeur_general' => ['billing.view', 'payments.view', 'payments.refund.approve', 'acct.view', 'acct.close'],
                'administrateur' => ['billing.view'],
            ],
            // Phase 4b. Séparation des tâches : le comptable saisit et décaisse, la direction approuve ; le caissier compte sa caisse.
            6 => [
                'comptable' => ['suppliers.manage', 'expenses.view', 'expenses.create', 'expenses.pay', 'treasury.transfer', 'reports.finance'],
                'caissier' => ['cash.close'],
                'directeur_antenne' => ['expenses.view', 'expenses.approve', 'reports.finance'],
                'directeur_general' => ['expenses.view', 'expenses.approve', 'reports.finance'],
            ],
            // Phase 4c. Contrats : direction. Paie : le comptable prépare et paie, la direction valide (jamais la même personne préparer/valider).
            7 => [
                'directeur_general' => ['hr.view', 'hr.manage', 'payroll.validate', 'subscriptions.view'],
                'directeur_antenne' => ['hr.view', 'hr.manage', 'payroll.validate', 'subscriptions.view'],
                'comptable' => ['hr.view', 'payroll.prepare', 'payroll.pay', 'subscriptions.view', 'subscriptions.transport', 'subscriptions.catering'],
                'responsable_transport' => ['subscriptions.view', 'subscriptions.transport'],
                'responsable_restauration' => ['subscriptions.view', 'subscriptions.catering'],
            ],
            // Phase 7a : internat. Le directeur d'antenne gère et partage ; la santé n'est lisible que par le personnel de santé (moindre privilège).
            10 => [
                'directeur_general' => ['boarding.view'],
                'directeur_antenne' => ['boarding.view', 'boarding.manage', 'boarding.log', 'boarding.share'],
                'surveillant_internat' => ['dashboard.view', 'boarding.view', 'boarding.log', 'appointments.view', 'leaves.request'],
                'infirmier' => ['boarding.view', 'boarding.log', 'boarding.health'],
                'responsable_departement' => ['boarding.view'],
            ],
            // Phase 7h : WhatsApp. Supervision réservée à la direction générale et à l'assistant de direction.
            21 => [
                'directeur_general' => ['whatsapp.view', 'whatsapp.manage'],
                'assistant_direction' => ['whatsapp.view'],
            ],
            // Phase 7g : site public. Publication à deux personnes ; demandes traitées par antenne.
            20 => [
                'directeur_general' => ['site.edit', 'site.publish', 'site.requests', 'site.manage'],
                'directeur_antenne' => ['site.edit', 'site.requests'],
                'assistant_direction' => ['site.edit', 'site.requests'],
            ],
            // Phase 7f bis : le comptable consulte les formations parentales de son périmètre (aucun accès aux dossiers de familles) pour facturer.
            19 => [
                'comptable' => ['coaching.view'],
            ],
            // Phase 7f : coaching parental. Le coach n'accède qu'à ses accompagnements ; les notes sont chiffrées.
            18 => [
                'directeur_general' => ['coaching.view'],
                'directeur_antenne' => ['coaching.view', 'coaching.manage', 'coaching.share'],
                'responsable_pedagogique' => ['coaching.view', 'coaching.manage', 'coaching.coach', 'coaching.share'],
                'responsable_departement' => ['coaching.view', 'coaching.coach'],
                'psychologue' => ['coaching.view', 'coaching.coach'],
                'educateur_specialise' => ['coaching.view', 'coaching.coach'],
            ],
            // Phase 7e bis : partage motivé des rapports de mission aux parents.
            17 => [
                'directeur_antenne' => ['intervention.share'],
                'responsable_pedagogique' => ['intervention.share'],
            ],
            // Phase 7e : interventions scolaires. Un rapport est validé par une autre personne que son auteur.
            16 => [
                'directeur_general' => ['intervention.view'],
                'directeur_antenne' => ['intervention.view', 'intervention.manage', 'intervention.validate'],
                'responsable_pedagogique' => ['intervention.view', 'intervention.manage', 'intervention.report', 'intervention.validate'],
                'responsable_departement' => ['intervention.view', 'intervention.report', 'intervention.validate'],
                'educateur_specialise' => ['intervention.view', 'intervention.report'],
                'enseignant' => ['intervention.view', 'intervention.report'],
                'psychologue' => ['intervention.view', 'intervention.report'],
                'orthophoniste' => ['intervention.view', 'intervention.report'],
            ],
            // Phase 7d bis : le comptable consulte les événements de son périmètre (lecture seule) pour facturer les inscriptions.
            15 => [
                'comptable' => ['leisure.view'],
            ],
            // Phase 7d : loisirs. L'encadrant n'accède qu'aux événements où il est affecté.
            14 => [
                'directeur_general' => ['leisure.view'],
                'directeur_antenne' => ['leisure.view', 'leisure.manage', 'leisure.animate'],
                'responsable_pedagogique' => ['leisure.view', 'leisure.manage', 'leisure.animate'],
                'educateur_specialise' => ['leisure.view', 'leisure.animate'],
                'enseignant' => ['leisure.view', 'leisure.animate'],
            ],
            // Phase 7c : soutien scolaire. L'enseignant n'accède qu'aux ateliers où il intervient.
            13 => [
                'directeur_general' => ['support.view'],
                'directeur_antenne' => ['support.view', 'support.manage', 'support.share'],
                'responsable_pedagogique' => ['support.view', 'support.manage', 'support.teach', 'support.share'],
                'enseignant' => ['support.view', 'support.teach'],
            ],
            // Phase 7b : formation AESH. Le directeur d'antenne valide ; qui a proposé un résultat ne peut pas le valider.
            12 => [
                'directeur_general' => ['aesh.view', 'aesh.validate'],
                'directeur_antenne' => ['aesh.view', 'aesh.manage', 'aesh.validate'],
                'responsable_pedagogique' => ['aesh.view', 'aesh.manage', 'aesh.teach'],
                'secretaire' => ['aesh.view', 'aesh.manage'],
                'comptable' => ['aesh.view'],
                'formateur_aesh' => ['dashboard.view', 'aesh.view', 'aesh.teach', 'leaves.request'],
            ],
            // Phase 7a bis : rapports d'internat (éducateurs rédigent ; responsables et direction relisent), personnel d'internat.
            11 => [
                'directeur_general' => ['boarding.review'],
                'directeur_antenne' => ['boarding.review', 'boarding.staff'],
                'responsable_departement' => ['boarding.review'],
                'responsable_pedagogique' => ['boarding.view', 'boarding.review'],
                'educateur_specialise' => ['boarding.view', 'boarding.log', 'boarding.report'],
            ],
            // Phase 5b (cahier des charges CESPSY). Relecture : direction et responsable de département ; l'assistant de direction n'a que le socle.
            9 => [
                'directeur_general' => ['clinical.review', 'dashboard.direction'],
                'directeur_antenne' => ['clinical.review', 'dashboard.direction'],
                'responsable_departement' => ['dashboard.view', 'clinical.review', 'clinical.supervise', 'sessions.view', 'attendance.view', 'dashboard.direction', 'appointments.view', 'leaves.request'],
                'assistant_direction' => ['dashboard.view', 'appointments.view', 'leaves.request'],
            ],
            // Phase 5. Portail parents : le secrétariat invite et répond ; la direction aussi. Les rôles cliniques n'y ont pas accès par défaut.
            8 => [
                'secretaire' => ['portal.invite', 'portal.requests.handle', 'portal.messages.staff'],
                'directeur_general' => ['portal.invite', 'portal.requests.handle', 'portal.messages.staff'],
                'directeur_antenne' => ['portal.invite', 'portal.requests.handle', 'portal.messages.staff'],
                'responsable_pedagogique' => ['portal.requests.handle', 'portal.messages.staff'],
            ],
        ];
    }

    public function __construct(private readonly Database $db)
    {
    }

    public function run(): void
    {
        $this->db->transaction(function (): void {
            $now = gmdate('Y-m-d H:i:s');
            if ((int) $this->db->value('SELECT COUNT(*) FROM establishments') === 0) {
                $eid = $this->db->insert('establishments', ['name' => 'EDUCARE CI', 'created_at' => $now, 'updated_at' => $now]);
                // Nom et code du siège : valeurs par défaut (question Q1 de docs/open-questions.md)
                $this->db->insert('antennes', [
                    'uuid' => Uuid::v4(), 'establishment_id' => $eid, 'code' => 'SIEGE', 'name' => 'Siège',
                    'is_headquarters' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            foreach (self::PERMISSIONS as $code => [$label, $sensitive]) {
                $this->db->execute(
                    'INSERT INTO permissions (code, label, is_sensitive) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE label = VALUES(label), is_sensitive = VALUES(is_sensitive)',
                    [$code, $label, $sensitive]
                );
            }
            foreach (self::roles() as $code => [$label, $type, $mfa]) {
                if ($this->db->one('SELECT id FROM roles WHERE code = ?', [$code]) === null) {
                    $this->db->insert('roles', [
                        'uuid' => Uuid::v4(), 'code' => $code, 'label' => $label, 'user_type' => $type,
                        'is_system' => 1, 'requires_mfa' => $mfa, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            $this->seedAccounting($now);
        $this->applyGrants($now);
            // super_admin : toujours toutes les permissions (rôle verrouillé)
            $this->db->execute(
                "INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.code = 'super_admin'"
            );
        });
    }

    /** Référentiel comptable SIMPLIFIÉ, marqué « à valider » par un expert-comptable (open-questions B3). Idempotent. */
    private function seedAccounting(string $now): void
    {
        $ref = 'SYSCOHADA-REV-SIMPLIFIE-A-VALIDER';
        $accounts = [
            ['101', 'Fonds propres / capital (à adapter au statut juridique)', 1, 'BILAN', 1], ['121', 'Report à nouveau créditeur', 1, 'BILAN', 1],
            ['131', 'Résultat net : excédent', 1, 'BILAN', 0], ['139', 'Résultat net : déficit', 1, 'BILAN', 0],
            ['401', 'Fournisseurs', 4, 'TIERS', 1], ['411', 'Clients (payeurs)', 4, 'TIERS', 0], ['419', 'Clients créditeurs, avances et acomptes', 4, 'TIERS', 0],
            ['421', 'Personnel, rémunérations dues', 4, 'TIERS', 1], ['431', 'Sécurité sociale', 4, 'TIERS', 1], ['471', 'Compte d\'attente', 4, 'TIERS', 1],
            ['521', 'Banques', 5, 'TRESORERIE', 0], ['571', 'Caisse', 5, 'TRESORERIE', 0], ['572', 'Mobile Money (compte à valider)', 5, 'TRESORERIE', 0],
            ['604', 'Achats de fournitures consommables', 6, 'GESTION', 1], ['605', 'Autres achats', 6, 'GESTION', 1], ['622', 'Locations et charges locatives', 6, 'GESTION', 1], ['661', 'Rémunérations du personnel', 6, 'GESTION', 1],
            ['7061', 'Droits d\'inscription', 7, 'GESTION', 0], ['7062', 'Scolarité et mensualités', 7, 'GESTION', 0], ['7063', 'Thérapies et accompagnement', 7, 'GESTION', 0],
            ['7064', 'Restauration', 7, 'GESTION', 0], ['7065', 'Transport', 7, 'GESTION', 0], ['7066', 'Activités', 7, 'GESTION', 0], ['7067', 'Internat', 7, 'GESTION', 0], ['7068', 'Formation', 7, 'GESTION', 0],
        ];
        foreach ($accounts as [$code, $label, $class, $type, $manual]) {
            $this->db->execute(
                'INSERT IGNORE INTO accounts (code, label, class, type, is_active, allow_manual_posting, referentiel_version, created_at) VALUES (?, ?, ?, ?, 1, ?, ?, ?)',
                [$code, $label, $class, $type, $manual, $ref, $now]
            );
        }
        foreach ([['VT', 'Journal des ventes', 'VT'], ['CA', 'Journal de caisse', 'CA'], ['BQ', 'Journal de banque et Mobile Money', 'BQ'], ['OD', 'Opérations diverses', 'OD'], ['AN', 'À-nouveaux', 'AN']] as [$c, $l, $k]) {
            $this->db->execute('INSERT IGNORE INTO journals (code, label, kind) VALUES (?, ?, ?)', [$c, $l, $k]);
        }
        foreach (['RECEIVABLE' => '411', 'ADVANCES' => '419', 'SUSPENSE' => '471'] as $role => $code) {
            $this->db->execute('INSERT IGNORE INTO posting_accounts (role_code, account_id) SELECT ?, id FROM accounts WHERE code = ?', [$role, $code]);
        }
        if ($this->db->one("SELECT 1 FROM settings WHERE antenne_id IS NULL AND setting_key = 'accounting.referential_validated'") === null) {
            $this->db->insert('settings', ['antenne_id' => null, 'setting_key' => 'accounting.referential_validated', 'setting_value' => '0', 'updated_at' => $now]);
        }
    }

    private function applyGrants(string $now): void
    {
        $row = $this->db->one("SELECT setting_value FROM settings WHERE antenne_id IS NULL AND setting_key = 'seed.grants_version'");
        if ($row === null) {
            // Base créée en Phase 1 (rôles déjà présents avec leurs permissions, sans marqueur) : la v1 est déjà appliquée.
            $hasV1 = (int) $this->db->value("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'directeur_antenne'") > 0;
            $current = $hasV1 ? 1 : 0;
        } else {
            $current = (int) $row['setting_value'];
        }
        $latest = $current;
        foreach (self::grants() as $version => $byRole) {
            if ($version <= $current) {
                continue;
            }
            foreach ($byRole as $role => $codes) {
                foreach ($codes as $pc) {
                    $this->db->execute(
                        'INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = ? AND p.code = ?',
                        [$role, $pc]
                    );
                }
            }
            $latest = max($latest, $version);
        }
        if ($row === null) {
            $this->db->insert('settings', ['antenne_id' => null, 'setting_key' => 'seed.grants_version', 'setting_value' => (string) $latest, 'updated_at' => $now]);
        } elseif ($latest !== $current) {
            $this->db->execute("UPDATE settings SET setting_value = ?, updated_at = ? WHERE antenne_id IS NULL AND setting_key = 'seed.grants_version'", [(string) $latest, $now]);
        }
    }
}
