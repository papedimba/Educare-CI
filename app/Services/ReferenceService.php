<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Validators\Validator;

/**
 * CRUD piloté par définitions pour les référentiels administratifs :
 * années scolaires, salles, services, classes/groupes. Les noms de tables/colonnes viennent
 * exclusivement de ce tableau (jamais de l'utilisateur).
 */
final class ReferenceService
{
    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array
    {
        return [
            'school-years' => [
                'table' => 'school_years', 'title' => 'Années scolaires', 'scoped' => false,
                'list' => ['label' => 'Libellé', 'start_date' => 'Début', 'end_date' => 'Fin', 'is_current' => 'En cours'],
                'fields' => [
                    'label' => ['label' => 'Libellé (ex. 2026-2027)', 'type' => 'text', 'rule' => 'required|max:40'],
                    'start_date' => ['label' => 'Date de début', 'type' => 'date', 'rule' => 'required|date'],
                    'end_date' => ['label' => 'Date de fin', 'type' => 'date', 'rule' => 'required|date'],
                    'is_current' => ['label' => 'Année en cours', 'type' => 'bool'],
                ],
            ],
            'rooms' => [
                'table' => 'rooms', 'title' => 'Salles', 'scoped' => true,
                'list' => ['antenne_name' => 'Antenne', 'name' => 'Nom', 'capacity' => 'Capacité', 'is_active' => 'Active'],
                'fields' => [
                    'antenne_id' => ['label' => 'Antenne', 'type' => 'antenne', 'rule' => 'required'],
                    'name' => ['label' => 'Nom', 'type' => 'text', 'rule' => 'required|max:120'],
                    'capacity' => ['label' => 'Capacité', 'type' => 'number', 'rule' => 'int'],
                    'is_active' => ['label' => 'Active', 'type' => 'bool'],
                ],
            ],
            'services' => [
                'table' => 'services', 'title' => 'Services', 'scoped' => true,
                'list' => ['antenne_name' => 'Antenne', 'name' => 'Nom', 'is_active' => 'Actif'],
                'fields' => [
                    'antenne_id' => ['label' => 'Antenne', 'type' => 'antenne', 'rule' => 'required'],
                    'name' => ['label' => 'Nom', 'type' => 'text', 'rule' => 'required|max:120'],
                    'is_active' => ['label' => 'Actif', 'type' => 'bool'],
                ],
            ],
            'groups' => [
                'table' => 'classes_groups', 'title' => 'Classes et groupes', 'scoped' => true,
                'list' => ['antenne_name' => 'Antenne', 'year_label' => 'Année', 'name' => 'Nom', 'kind' => 'Type', 'capacity' => 'Capacité', 'is_active' => 'Actif'],
                'fields' => [
                    'antenne_id' => ['label' => 'Antenne', 'type' => 'antenne', 'rule' => 'required'],
                    'school_year_id' => ['label' => 'Année scolaire', 'type' => 'school_year', 'rule' => 'required'],
                    'name' => ['label' => 'Nom', 'type' => 'text', 'rule' => 'required|max:120'],
                    'kind' => ['label' => 'Type', 'type' => 'select', 'options' => ['CLASSE' => 'Classe', 'GROUPE' => 'Groupe'], 'rule' => 'required|in:CLASSE,GROUPE'],
                    'capacity' => ['label' => 'Capacité', 'type' => 'number', 'rule' => 'int'],
                    'is_active' => ['label' => 'Actif', 'type' => 'bool'],
                ],
            ],
        ];
    }

    public function __construct(private readonly Database $db, private readonly AuditLogger $audit)
    {
    }

    /** @return array<string,mixed> */
    public function definition(string $entity): array
    {
        return self::definitions()[$entity] ?? throw HttpException::notFound();
    }

    /** @return list<array<string,mixed>> */
    public function list(string $entity, Scope $scope): array
    {
        $d = $this->definition($entity);
        $t = $d['table'];
        if (!$d['scoped']) {
            return $this->db->all("SELECT * FROM `$t` ORDER BY start_date DESC");
        }
        [$cond, $p] = $scope->sql("t.antenne_id");
        $year = $t === 'classes_groups' ? ', y.label AS year_label' : '';
        $join = $t === 'classes_groups' ? 'JOIN school_years y ON y.id = t.school_year_id' : '';
        return $this->db->all(
            "SELECT t.*, a.name AS antenne_name $year FROM `$t` t JOIN antennes a ON a.id = t.antenne_id $join WHERE $cond ORDER BY a.name, t.name",
            $p
        );
    }

    /** @return array<string,mixed> */
    public function find(string $entity, string $uuid, Scope $scope): array
    {
        $d = $this->definition($entity);
        $row = $this->db->one('SELECT * FROM `' . $d['table'] . '` WHERE uuid = ?', [$uuid]);
        if ($row === null || ($d['scoped'] && !$scope->allows((int) $row['antenne_id']))) {
            throw HttpException::notFound();
        }
        return $row;
    }

    /** @param array<string,mixed> $in */
    public function create(Actor $actor, string $entity, array $in, Request $request): string
    {
        $d = $this->definition($entity);
        $data = $this->clean($actor, $d, $in);
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($d, $data, $uuid, $now, $actor, $entity, $request): void {
            $this->db->insert($d['table'], $data + ['uuid' => $uuid, 'created_at' => $now, 'updated_at' => $now]);
            $this->afterWrite($d, $data, $uuid);
            $this->audit->log("reference.$entity.created", $actor->id, $d['table'], $uuid, null, $data, $data['antenne_id'] ?? null, $request);
        });
        return $uuid;
    }

    /** @param array<string,mixed> $in */
    public function update(Actor $actor, string $entity, string $uuid, array $in, Request $request): void
    {
        $d = $this->definition($entity);
        $row = $this->find($entity, $uuid, $actor->scope);
        $data = $this->clean($actor, $d, $in, $row);
        $this->db->transaction(function () use ($d, $data, $uuid, $row, $actor, $entity, $request): void {
            $this->db->update($d['table'], $data + ['updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $row['id']]);
            $this->afterWrite($d, $data, $uuid);
            $this->audit->log("reference.$entity.updated", $actor->id, $d['table'], $uuid, array_intersect_key($row, $data), $data, $data['antenne_id'] ?? (int) ($row['antenne_id'] ?? 0) ?: null, $request);
        });
    }

    /** @return list<array<string,mixed>> */
    public function schoolYears(): array
    {
        return $this->db->all('SELECT id, uuid, label, is_current FROM school_years ORDER BY start_date DESC');
    }

    /** @param array<string,mixed> $d @param array<string,mixed> $data */
    private function afterWrite(array $d, array $data, string $uuid): void
    {
        // Une seule année scolaire « en cours »
        if ($d['table'] === 'school_years' && !empty($data['is_current'])) {
            $this->db->execute('UPDATE school_years SET is_current = 0 WHERE uuid <> ?', [$uuid]);
        }
    }

    /**
     * @param array<string,mixed> $d @param array<string,mixed> $in @param array<string,mixed>|null $existing
     * @return array<string,mixed> colonnes validées
     */
    private function clean(Actor $actor, array $d, array $in, ?array $existing = null): array
    {
        $rules = [];
        $labels = [];
        foreach ($d['fields'] as $name => $f) {
            if (isset($f['rule'])) {
                $rules[$name] = $f['rule'];
                $labels[$name] = $f['label'];
            }
        }
        $errors = Validator::validate($in, $rules, $labels);
        $data = [];
        if (!$d['scoped'] && !$actor->scope->isAll()) {
            throw HttpException::forbidden(); // référentiel global : direction centrale seulement
        }
        foreach ($d['fields'] as $name => $f) {
            $raw = $in[$name] ?? null;
            switch ($f['type']) {
                case 'bool':
                    $data[$name] = empty($raw) ? 0 : 1;
                    break;
                case 'number':
                    $data[$name] = ($raw === null || $raw === '') ? null : (int) $raw;
                    break;
                case 'antenne':
                    $id = ctype_digit((string) $raw) ? (int) $raw : 0;
                    if (!$actor->scope->allows($id) || $this->db->value('SELECT COUNT(*) FROM antennes WHERE id = ?', [$id]) < 1) {
                        $errors[$name] = 'Antenne invalide ou hors de votre périmètre.';
                    }
                    $data[$name] = $id;
                    break;
                case 'school_year':
                    $id = ctype_digit((string) $raw) ? (int) $raw : 0;
                    if ($this->db->value('SELECT COUNT(*) FROM school_years WHERE id = ?', [$id]) < 1) {
                        $errors[$name] = 'Année scolaire invalide.';
                    }
                    $data[$name] = $id;
                    break;
                default:
                    $data[$name] = is_string($raw) ? trim($raw) : $raw;
            }
        }
        if (($d['table'] === 'school_years') && !isset($errors['end_date']) && !isset($errors['start_date'])
            && ($data['end_date'] ?? '') <= ($data['start_date'] ?? '')) {
            $errors['end_date'] = 'La date de fin doit être postérieure à la date de début.';
        }
        // Unicité (message clair plutôt qu'une erreur SQL)
        if ($errors === [] && $d['scoped']) {
            $dup = $this->db->value(
                'SELECT COUNT(*) FROM `' . $d['table'] . '` WHERE antenne_id = ? AND name = ?'
                . ($d['table'] === 'classes_groups' ? ' AND school_year_id = ' . (int) $data['school_year_id'] : '')
                . ($existing ? ' AND id <> ' . (int) $existing['id'] : ''),
                [$data['antenne_id'], $data['name']]
            );
            if ($dup > 0) {
                $errors['name'] = 'Ce nom existe déjà pour cette antenne.';
            }
        }
        if ($existing !== null && $d['scoped'] && !$actor->scope->allows((int) $existing['antenne_id'])) {
            throw HttpException::notFound();
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $data;
    }
}
