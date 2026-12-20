<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;
use App\Validators\Validator;

final class GuardianService
{
    public const RELATIONSHIPS = ['PERE' => 'Père', 'MERE' => 'Mère', 'TUTEUR' => 'Tuteur / tutrice', 'GRAND_PARENT' => 'Grand-parent', 'FRATRIE' => 'Frère / sœur majeur(e)', 'AUTRE' => 'Autre'];

    /** Droits du portail (appliqués en Phase 5 ; stockés et historisés dès maintenant). */
    public const PORTAL_PERMISSIONS = [
        'portal.attendance.view' => 'Voir présences et absences',
        'portal.appointments.view' => 'Voir les rendez-vous',
        'portal.appointments.request' => 'Demander un rendez-vous',
        'portal.followups.view' => 'Voir les suivis partagés',
        'portal.followups.reply' => 'Répondre aux suivis et signaler une difficulté',
        'portal.boarding.view' => 'Voir le suivi de l\'internat partagé',
        'portal.support.view' => 'Voir le soutien scolaire (présences et objectifs partagés)',
        'portal.intervention.view' => 'Voir les rapports d\'intervention scolaire partagés',
        'portal.coaching.view' => 'Voir le suivi de coaching parental partagé',
        'portal.coaching.register' => 'S\'inscrire aux formations parentales',
        'portal.leisure.register' => 'Inscrire l\'enfant à un événement de loisirs (vaut autorisation parentale)',
        'portal.leisure.view' => 'Voir les loisirs (événements auxquels l\'enfant est inscrit)',
        'portal.documents.view' => 'Voir les documents partagés',
        'portal.invoices.view' => 'Voir les factures',
        'portal.payments.make' => 'Payer en ligne',
        'portal.messages.use' => 'Messagerie',
        'portal.notifications.receive' => 'Recevoir les notifications',
        'portal.requests.create' => 'Faire des demandes administratives',
    ];

    private const PHONE = '/^[+0-9 .()-]{6,25}$/';

    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly Crypto $crypto,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array<string,bool> droits par défaut (voir docs/permissions-matrix.md §4) */
    public static function defaultPermissions(bool $authority, bool $financial): array
    {
        return [
            'portal.attendance.view' => true,
            'portal.appointments.view' => true,
            'portal.appointments.request' => $authority,
            'portal.followups.view' => $authority,
            'portal.followups.reply' => $authority,
            'portal.boarding.view' => $authority,
            'portal.support.view' => $authority,
            'portal.leisure.view' => $authority,
            'portal.leisure.register' => $authority,
            'portal.coaching.view' => $authority,
            'portal.coaching.register' => $authority,
            'portal.intervention.view' => $authority,
            'portal.documents.view' => $authority,
            'portal.invoices.view' => $financial,
            'portal.payments.make' => $financial,
            'portal.messages.use' => true,
            'portal.notifications.receive' => true,
            'portal.requests.create' => $authority,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function listForChild(int $childId): array
    {
        $rows = $this->db->all(
            'SELECT cg.*, g.uuid AS guardian_uuid, g.user_id, g.last_name, g.first_name, g.phone, g.phone_alt, g.email, g.address, g.profession, g.id_document_no
             FROM child_guardians cg JOIN guardians g ON g.id = cg.guardian_id WHERE cg.child_id = ? ORDER BY cg.valid_to IS NOT NULL, cg.is_primary DESC, g.last_name',
            [$childId]
        );
        foreach ($rows as &$r) {
            $r['id_masked'] = $this->maskedId($r['id_document_no']);
            unset($r['id_document_no']); // jamais de valeur chiffrée/claire dans les vues
        }
        return $rows;
    }

    private function maskedId(?string $enc): ?string
    {
        if ($enc === null || $enc === '') {
            return null;
        }
        try {
            $plain = $this->crypto->decrypt($enc, 'guardian_id');
        } catch (\Throwable) {
            return '(illisible)';
        }
        return str_repeat('•', max(0, mb_strlen($plain) - 3)) . mb_substr($plain, -3);
    }

    /** @return array<string,bool> droits effectifs du lien */
    public function permissionsOf(int $linkId): array
    {
        $out = array_fill_keys(array_keys(self::PORTAL_PERMISSIONS), false);
        foreach ($this->db->all('SELECT permission_code, granted FROM guardian_permissions WHERE child_guardian_id = ? AND valid_to IS NULL', [$linkId]) as $r) {
            $out[$r['permission_code']] = (bool) $r['granted'];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> responsables d'enfants du périmètre (pour lier un fratrie), sans données de contact */
    public function linkableGuardians(Scope $scope): array
    {
        [$cond, $p] = $scope->sql('c.current_antenne_id');
        return $this->db->all(
            "SELECT DISTINCT g.uuid, g.last_name, g.first_name FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id
             JOIN children c ON c.id = cg.child_id WHERE $cond ORDER BY g.last_name, g.first_name LIMIT 300",
            $p
        );
    }

    /** @param array<string,mixed> $in */
    public function addNew(Actor $actor, string $childUuid, array $in, Request $request): string
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $errors = $this->validatePerson($in) + $this->validateLink($in);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->db->transaction(function () use ($actor, $child, $in, $request): string {
            $now = gmdate('Y-m-d H:i:s');
            $gUuid = Uuid::v4();
            $gid = $this->db->insert('guardians', $this->personData($in) + [
                'uuid' => $gUuid, 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $link = $this->createLink($actor, $child, $gid, $in, $now);
            $this->audit->log('guardian.created', $actor->id, 'guardian', $gUuid, null, ['child' => $child['uuid'], 'relationship' => $in['relationship']], (int) $child['current_antenne_id'], $request);
            return $link;
        });
    }

    /** @param array<string,mixed> $in */
    public function linkExisting(Actor $actor, string $childUuid, string $guardianUuid, array $in, Request $request): string
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $errors = $this->validateLink($in);
        $g = $this->db->one('SELECT g.* FROM guardians g WHERE g.uuid = ?', [$guardianUuid]);
        // Le responsable doit déjà être rattaché à un enfant visible par l'acteur (pas d'énumération globale).
        $visible = $g !== null && in_array($guardianUuid, array_column($this->linkableGuardians($actor->scope), 'uuid'), true);
        if (!$visible) {
            $errors['guardian'] = 'Responsable introuvable dans votre périmètre.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->db->transaction(function () use ($actor, $child, $g, $in, $request): string {
            if ($this->db->value('SELECT COUNT(*) FROM child_guardians WHERE child_id = ? AND guardian_id = ? AND valid_to IS NULL', [$child['id'], $g['id']]) > 0) {
                throw new ValidationException(['guardian' => 'Ce responsable est déjà lié à cet enfant.']);
            }
            $link = $this->createLink($actor, $child, (int) $g['id'], $in, gmdate('Y-m-d H:i:s'));
            $this->audit->log('guardian.linked', $actor->id, 'guardian', $g['uuid'], null, ['child' => $child['uuid']], (int) $child['current_antenne_id'], $request);
            return $link;
        });
    }

    /** @param array<string,mixed> $child @param array<string,mixed> $in */
    private function createLink(Actor $actor, array $child, int $guardianId, array $in, string $now): string
    {
        $authority = !empty($in['has_parental_authority']);
        $financial = !empty($in['is_financial_responsible']);
        $primary = !empty($in['is_primary']);
        if ($primary) {
            $this->db->execute('UPDATE child_guardians SET is_primary = 0 WHERE child_id = ? AND valid_to IS NULL', [$child['id']]);
        }
        $uuid = Uuid::v4();
        $linkId = $this->db->insert('child_guardians', [
            'uuid' => $uuid, 'child_id' => $child['id'], 'guardian_id' => $guardianId, 'relationship' => (string) $in['relationship'],
            'has_parental_authority' => $authority ? 1 : 0, 'is_primary' => $primary ? 1 : 0, 'is_financial_responsible' => $financial ? 1 : 0,
            'restriction_note' => $this->nullable($in['restriction_note'] ?? null), 'active_key' => 1, 'valid_from' => $now,
        ]);
        foreach (self::defaultPermissions($authority, $financial) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $linkId, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'granted_by' => $actor->id, 'valid_from' => $now]);
        }
        return $uuid;
    }

    /** @return array<string,mixed> lien + enfant, ou 404 */
    public function findLink(Actor $actor, string $childUuid, string $linkUuid): array
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $link = $this->db->one(
            'SELECT cg.*, g.uuid AS guardian_uuid, g.last_name, g.first_name, g.phone, g.phone_alt, g.email, g.address, g.profession
             FROM child_guardians cg JOIN guardians g ON g.id = cg.guardian_id WHERE cg.uuid = ? AND cg.child_id = ?',
            [$linkUuid, $child['id']]
        ) ?? throw HttpException::notFound();
        return ['child' => $child, 'link' => $link];
    }

    /** @param array<string,mixed> $in  champs identité du responsable + drapeaux + permissions[] */
    public function updateLink(Actor $actor, string $childUuid, string $linkUuid, array $in, Request $request): void
    {
        ['child' => $child, 'link' => $link] = $this->findLink($actor, $childUuid, $linkUuid);
        if ($link['valid_to'] !== null) {
            throw new ValidationException(['link' => 'Ce lien est clos : il ne peut plus être modifié.']);
        }
        $errors = $this->validatePerson($in) + $this->validateLink($in);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->db->transaction(function () use ($actor, $child, $link, $in, $request): void {
            $now = gmdate('Y-m-d H:i:s');
            $person = $this->personData($in);
            if (($in['id_document_no'] ?? '') === '') { // champ vide = ne pas modifier la valeur chiffrée existante
                unset($person['id_document_no']);
            }
            $this->db->update('guardians', $person + ['updated_at' => $now], ['id' => $link['guardian_id']]);
            if (!empty($in['is_primary'])) {
                $this->db->execute('UPDATE child_guardians SET is_primary = 0 WHERE child_id = ? AND valid_to IS NULL AND id <> ?', [$child['id'], $link['id']]);
            }
            $flags = [
                'relationship' => (string) $in['relationship'], 'has_parental_authority' => empty($in['has_parental_authority']) ? 0 : 1,
                'is_primary' => empty($in['is_primary']) ? 0 : 1, 'is_financial_responsible' => empty($in['is_financial_responsible']) ? 0 : 1,
                'restriction_note' => $this->nullable($in['restriction_note'] ?? null),
            ];
            $this->db->update('child_guardians', $flags, ['id' => $link['id']]);

            // Droits du portail : historisés (clôture de la ligne courante puis nouvelle ligne si changement)
            $wanted = array_key_exists('permissions_submitted', $in)
                ? array_fill_keys(array_keys(self::PORTAL_PERMISSIONS), false)
                : $this->permissionsOf((int) $link['id']);
            foreach ((array) ($in['permissions'] ?? []) as $code) {
                if (is_string($code) && isset($wanted[$code])) {
                    $wanted[$code] = true;
                }
            }
            $current = $this->permissionsOf((int) $link['id']);
            foreach ($wanted as $code => $granted) {
                if (($current[$code] ?? false) !== $granted) {
                    $this->db->execute('UPDATE guardian_permissions SET valid_to = ? WHERE child_guardian_id = ? AND permission_code = ? AND valid_to IS NULL', [$now, $link['id'], $code]);
                    $this->db->insert('guardian_permissions', ['child_guardian_id' => $link['id'], 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'granted_by' => $actor->id, 'valid_from' => $now]);
                }
            }
            $before = array_intersect_key($link, $flags);
            $this->audit->log('guardian.link_updated', $actor->id, 'child_guardian', $link['uuid'], $before + ['permissions' => $current], $flags + ['permissions' => $wanted], (int) $child['current_antenne_id'], $request);
        });
    }

    public function endLink(Actor $actor, string $childUuid, string $linkUuid, string $reason, Request $request): void
    {
        ['child' => $child, 'link' => $link] = $this->findLink($actor, $childUuid, $linkUuid);
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new ValidationException(['reason' => 'Un motif de 5 à 500 caractères est obligatoire.']);
        }
        if ($link['valid_to'] !== null) {
            throw new ValidationException(['link' => 'Ce lien est déjà clos.']);
        }
        $this->db->transaction(function () use ($child, $link, $reason, $actor, $request): void {
            $now = gmdate('Y-m-d H:i:s');
            $this->db->update('child_guardians', ['valid_to' => $now, 'active_key' => null, 'end_reason' => $reason, 'is_primary' => 0], ['id' => $link['id']]);
            $this->db->execute('UPDATE guardian_permissions SET valid_to = ? WHERE child_guardian_id = ? AND valid_to IS NULL', [$now, $link['id']]);
            $this->audit->log('guardian.link_ended', $actor->id, 'child_guardian', $link['uuid'], null, ['reason' => $reason], (int) $child['current_antenne_id'], $request);
        });
    }

    // ---- contacts d'urgence ----

    /** @return list<array<string,mixed>> */
    public function emergencyContacts(int $childId): array
    {
        return $this->db->all('SELECT * FROM emergency_contacts WHERE child_id = ? ORDER BY priority, id', [$childId]);
    }

    /** @param array<string,mixed> $in */
    public function addEmergencyContact(Actor $actor, string $childUuid, array $in, Request $request): void
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $errors = Validator::validate($in, [
            'name' => 'required|max:150', 'phone' => 'required|regex:' . self::PHONE, 'relationship' => 'max:60', 'priority' => 'int',
        ], ['name' => 'Nom', 'phone' => 'Téléphone', 'relationship' => 'Lien', 'priority' => 'Priorité']);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $this->db->insert('emergency_contacts', [
            'uuid' => $uuid, 'child_id' => $child['id'], 'name' => trim((string) $in['name']), 'phone' => trim((string) $in['phone']),
            'relationship' => $this->nullable($in['relationship'] ?? null), 'priority' => min(9, max(1, (int) ($in['priority'] ?? 1))),
            'authorized_pickup' => empty($in['authorized_pickup']) ? 0 : 1, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('emergency_contact.added', $actor->id, 'child', $childUuid, null, ['contact' => $uuid], (int) $child['current_antenne_id'], $request);
    }

    public function deleteEmergencyContact(Actor $actor, string $childUuid, string $contactUuid, Request $request): void
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $c = $this->db->one('SELECT * FROM emergency_contacts WHERE uuid = ? AND child_id = ?', [$contactUuid, $child['id']]) ?? throw HttpException::notFound();
        $this->db->execute('DELETE FROM emergency_contacts WHERE id = ?', [$c['id']]);
        $this->audit->log('emergency_contact.deleted', $actor->id, 'child', $childUuid, ['name' => $c['name'], 'phone' => $c['phone']], null, (int) $child['current_antenne_id'], $request);
    }

    // ---- validation / mapping ----

    /** @param array<string,mixed> $in @return array<string,string> */
    private function validatePerson(array $in): array
    {
        $e = Validator::validate($in, [
            'last_name' => 'required|max:100', 'first_name' => 'required|max:100', 'phone' => 'required|regex:' . self::PHONE,
            'phone_alt' => 'regex:' . self::PHONE, 'email' => 'email|max:190', 'address' => 'max:255', 'profession' => 'max:120', 'id_document_no' => 'max:60',
        ], ['last_name' => 'Nom', 'first_name' => 'Prénoms', 'phone' => 'Téléphone', 'phone_alt' => 'Autre téléphone', 'email' => 'E-mail',
            'address' => 'Adresse', 'profession' => 'Profession', 'id_document_no' => 'N° de pièce d\'identité']);
        return $e;
    }

    /** @param array<string,mixed> $in @return array<string,string> */
    private function validateLink(array $in): array
    {
        return Validator::validate($in, ['relationship' => 'required|in:' . implode(',', array_keys(self::RELATIONSHIPS)), 'restriction_note' => 'max:500'],
            ['relationship' => 'Lien de parenté', 'restriction_note' => 'Restriction']);
    }

    /** @param array<string,mixed> $in @return array<string,mixed> */
    private function personData(array $in): array
    {
        $idno = trim((string) ($in['id_document_no'] ?? ''));
        return [
            'last_name' => mb_strtoupper(trim((string) $in['last_name'])), 'first_name' => trim((string) $in['first_name']),
            'phone' => trim((string) $in['phone']), 'phone_alt' => $this->nullable($in['phone_alt'] ?? null),
            'email' => ($e = $this->nullable($in['email'] ?? null)) === null ? null : mb_strtolower($e),
            'address' => $this->nullable($in['address'] ?? null), 'profession' => $this->nullable($in['profession'] ?? null),
            'id_document_no' => $idno === '' ? null : $this->crypto->encrypt($idno, 'guardian_id'),
        ];
    }

    private function nullable(mixed $v): ?string
    {
        $v = trim((string) ($v ?? ''));
        return $v === '' ? null : $v;
    }
}
