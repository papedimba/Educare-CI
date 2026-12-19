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
    ];

    private const BASIC = ['dashboard.view'];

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
            'responsable_transport' => ['Responsable transport', 'STAFF', 0],
            'responsable_restauration' => ['Responsable restauration', 'STAFF', 0],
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
            $this->applyGrants($now);
            // super_admin : toujours toutes les permissions (rôle verrouillé)
            $this->db->execute(
                "INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.code = 'super_admin'"
            );
        });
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
