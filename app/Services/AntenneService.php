<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Validators\Validator;

final class AntenneService
{
    public function __construct(
        private readonly Database $db,
        private readonly AntenneRepository $antennes,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string,mixed> $in */
    public function create(Actor $actor, array $in, Request $request): string
    {
        // Créer une antenne est une décision de direction centrale : périmètre global requis.
        if (!$actor->scope->isAll()) {
            throw HttpException::forbidden();
        }
        $errors = Validator::validate($in, [
            'code' => 'required|regex:/^[A-Z0-9_-]{2,30}$/', 'name' => 'required|max:190|min:2',
            'address' => 'max:255', 'phone' => 'max:40',
        ], ['code' => 'Code', 'name' => 'Nom', 'address' => 'Adresse', 'phone' => 'Téléphone']);
        if (!isset($errors['code']) && $this->db->value('SELECT COUNT(*) FROM antennes WHERE code = ?', [$in['code'] ?? '']) > 0) {
            $errors['code'] = 'Ce code est déjà utilisé.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('antennes', [
            'uuid' => $uuid, 'establishment_id' => $this->antennes->establishmentId(),
            'code' => (string) $in['code'], 'name' => trim((string) $in['name']),
            'address' => trim((string) ($in['address'] ?? '')) ?: null, 'phone' => trim((string) ($in['phone'] ?? '')) ?: null,
            'is_headquarters' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('antenne.created', $actor->id, 'antenne', $uuid, null, ['code' => $in['code'], 'name' => $in['name']], $id, $request);
        return $uuid;
    }

    /** @param array<string,mixed> $in */
    public function update(Actor $actor, string $uuid, array $in, Request $request): void
    {
        $a = $this->antennes->findByUuidInScope($uuid, $actor->scope) ?? throw HttpException::notFound();
        $errors = Validator::validate($in, ['name' => 'required|max:190|min:2', 'address' => 'max:255', 'phone' => 'max:40'],
            ['name' => 'Nom', 'address' => 'Adresse', 'phone' => 'Téléphone']);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $active = empty($in['is_active']) ? 0 : 1;
        if ($active === 0 && (int) $a['is_headquarters'] === 1) {
            throw new ValidationException(['is_active' => 'Le siège ne peut pas être désactivé.']);
        }
        $new = [
            'name' => trim((string) $in['name']), 'address' => trim((string) ($in['address'] ?? '')) ?: null,
            'phone' => trim((string) ($in['phone'] ?? '')) ?: null, 'is_active' => $active, 'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        $this->db->update('antennes', $new, ['id' => $a['id']]);
        $this->audit->log('antenne.updated', $actor->id, 'antenne', $uuid,
            ['name' => $a['name'], 'address' => $a['address'], 'phone' => $a['phone'], 'is_active' => (int) $a['is_active']],
            $new, (int) $a['id'], $request);
    }
}
