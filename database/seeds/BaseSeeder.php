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
    ];

    private const BASIC = ['dashboard.view'];
    private const DA = [
        'dashboard.view', 'admin.antennes.view', 'admin.antennes.update', 'admin.users.view', 'admin.users.create', 'admin.users.update',
        'admin.reference.view', 'admin.reference.create', 'admin.reference.update', 'audit.logs.view',
    ];

    /** code => [libellé, type, requires_mfa, permissions|'*'] */
    public static function roles(): array
    {
        return [
            'super_admin' => ['Super administrateur', 'STAFF', 1, '*'],
            'directeur_general' => ['Directeur général', 'STAFF', 1, ['dashboard.view', 'admin.antennes.view', 'admin.users.view', 'admin.reference.view', 'audit.logs.view']],
            'directeur_antenne' => ['Directeur d\'antenne', 'STAFF', 1, self::DA],
            'administrateur' => ['Administrateur', 'STAFF', 0, ['dashboard.view', 'admin.antennes.view', 'admin.users.view', 'admin.users.create', 'admin.users.update', 'admin.reference.view', 'admin.reference.create', 'admin.reference.update']],
            'secretaire' => ['Secrétaire', 'STAFF', 0, self::BASIC],
            'responsable_pedagogique' => ['Responsable pédagogique', 'STAFF', 0, self::BASIC],
            'enseignant' => ['Enseignant', 'STAFF', 0, self::BASIC],
            'educateur_specialise' => ['Éducateur spécialisé', 'STAFF', 0, self::BASIC],
            'psychologue' => ['Psychologue', 'STAFF', 1, self::BASIC],
            'orthophoniste' => ['Orthophoniste', 'STAFF', 0, self::BASIC],
            'psychomotricien' => ['Psychomotricien', 'STAFF', 0, self::BASIC],
            'ergotherapeute' => ['Ergothérapeute', 'STAFF', 0, self::BASIC],
            'kinesitherapeute' => ['Kinésithérapeute', 'STAFF', 0, self::BASIC],
            'infirmier' => ['Personnel infirmier', 'STAFF', 1, self::BASIC],
            'comptable' => ['Comptable', 'STAFF', 1, self::BASIC],
            'caissier' => ['Caissier', 'STAFF', 1, self::BASIC],
            'responsable_transport' => ['Responsable transport', 'STAFF', 0, self::BASIC],
            'responsable_restauration' => ['Responsable restauration', 'STAFF', 0, self::BASIC],
            'parent' => ['Parent', 'GUARDIAN', 0, []],
            'responsable_legal' => ['Responsable légal', 'GUARDIAN', 0, []],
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
            foreach (self::roles() as $code => [$label, $type, $mfa, $perms]) {
                $existing = $this->db->one('SELECT id FROM roles WHERE code = ?', [$code]);
                $isNew = $existing === null;
                $id = $isNew
                    ? $this->db->insert('roles', [
                        'uuid' => Uuid::v4(), 'code' => $code, 'label' => $label, 'user_type' => $type,
                        'is_system' => 1, 'requires_mfa' => $mfa, 'created_at' => $now, 'updated_at' => $now,
                    ])
                    : (int) $existing['id'];
                if ($isNew || $code === 'super_admin') {
                    $codes = $perms === '*' ? array_keys(self::PERMISSIONS) : $perms;
                    foreach ($codes as $pc) {
                        $this->db->execute(
                            'INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE code = ?',
                            [$id, $pc]
                        );
                    }
                }
            }
        });
    }
}
