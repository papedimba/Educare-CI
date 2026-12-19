<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Modèles d'évaluation (grilles). Globaux, sans donnée d'enfant. Toute modification crée une nouvelle version ;
 * les évaluations déjà rédigées gardent un instantané de leur grille (le contenu reste lisible même si le modèle évolue).
 * Saisie : une ligne par critère « libellé | type | paramètre » avec type = echelle (0-4), texte, choix (A,B,C).
 */
final class AssessmentTemplateService
{
    public const MAX_ITEMS = 40;

    public function __construct(private readonly Database $db, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array<string,mixed>> @throws ValidationException */
    public static function parseItems(string $text): array
    {
        $items = [];
        $errors = [];
        foreach (preg_split('/\R/u', trim($text)) ?: [] as $n => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $label = $parts[0];
            $type = mb_strtolower($parts[1] ?? 'texte');
            $param = $parts[2] ?? '';
            $ln = $n + 1;
            if ($label === '' || mb_strlen($label) > 200) {
                $errors['items'] = "Ligne $ln : libellé obligatoire (200 caractères maximum).";
                break;
            }
            $id = 'i' . (count($items) + 1);
            if (in_array($type, ['echelle', 'échelle', 'scale'], true)) {
                if (!preg_match('/^(\d{1,2})-(\d{1,2})$/', $param, $m) || (int) $m[1] >= (int) $m[2] || (int) $m[2] > 20) {
                    $errors['items'] = "Ligne $ln : échelle attendue sous la forme 0-4 (20 maximum).";
                    break;
                }
                $items[] = ['id' => $id, 'label' => $label, 'type' => 'scale', 'min' => (int) $m[1], 'max' => (int) $m[2]];
            } elseif (in_array($type, ['texte', 'text'], true)) {
                $items[] = ['id' => $id, 'label' => $label, 'type' => 'text'];
            } elseif (in_array($type, ['choix', 'choice'], true)) {
                $opts = array_values(array_unique(array_filter(array_map('trim', explode(',', $param)), static fn ($o) => $o !== '' && mb_strlen($o) <= 60)));
                if (count($opts) < 2 || count($opts) > 12) {
                    $errors['items'] = "Ligne $ln : de 2 à 12 choix séparés par des virgules.";
                    break;
                }
                $items[] = ['id' => $id, 'label' => $label, 'type' => 'choice', 'options' => $opts];
            } else {
                $errors['items'] = "Ligne $ln : type inconnu (echelle, texte ou choix).";
                break;
            }
            if (count($items) > self::MAX_ITEMS) {
                $errors['items'] = 'Maximum ' . self::MAX_ITEMS . ' critères.';
                break;
            }
        }
        if ($errors === [] && $items === []) {
            $errors['items'] = 'Ajoutez au moins un critère.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $items;
    }

    /** @param list<array<string,mixed>> $items */
    public static function itemsToText(array $items): string
    {
        $out = [];
        foreach ($items as $i) {
            $out[] = $i['label'] . '|' . match ($i['type']) {
                'scale' => 'echelle|' . $i['min'] . '-' . $i['max'],
                'choice' => 'choix|' . implode(',', $i['options']),
                default => 'texte',
            };
        }
        return implode("\n", $out);
    }

    /** @return list<array<string,mixed>> modèles actifs */
    public function active(): array
    {
        return $this->db->all("SELECT uuid, name, specialty, version FROM assessment_templates WHERE status = 'ACTIF' ORDER BY name LIMIT 200");
    }

    /** @return list<array<string,mixed>> toutes versions */
    public function all(): array
    {
        return $this->db->all('SELECT t.uuid, t.name, t.specialty, t.version, t.status, t.created_at, u.display_name AS author FROM assessment_templates t JOIN users u ON u.id = t.created_by ORDER BY t.name, t.version DESC LIMIT 500');
    }

    /** @return array<string,mixed> */
    public function find(string $uuid): array
    {
        $t = $this->db->one('SELECT * FROM assessment_templates WHERE uuid = ?', [$uuid]);
        if ($t === null) {
            throw HttpException::notFound();
        }
        $t['items'] = json_decode((string) $t['items_json'], true) ?: [];
        return $t;
    }

    /** @return array<string,mixed> modèle ACTIF (instantané) */
    public function findActive(string $uuid): array
    {
        $t = $this->db->one("SELECT * FROM assessment_templates WHERE uuid = ? AND status = 'ACTIF'", [$uuid]);
        if ($t === null) {
            throw new ValidationException(['template' => 'Modèle introuvable ou retiré.']);
        }
        $t['items'] = json_decode((string) $t['items_json'], true) ?: [];
        return $t;
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        [$name, $specialty, $items] = $this->validate($in);
        if ((int) $this->db->value('SELECT COUNT(*) FROM assessment_templates WHERE name = ?', [$name]) > 0) {
            throw new ValidationException(['name' => 'Ce nom existe déjà : modifiez le modèle existant pour créer une nouvelle version.']);
        }
        return $this->insert($actor, $name, $specialty, $items, 1, null, 'template.created', $request);
    }

    /** Nouvelle version : l'ancienne est retirée mais reste consultable. @param array<string,mixed> $in */
    public function newVersion(Actor $actor, string $uuid, array $in, Request $request): string
    {
        [, $specialty, $items] = $this->validate($in, false);
        return $this->db->transaction(function () use ($actor, $uuid, $specialty, $items, $request): string {
            $old = $this->db->one('SELECT * FROM assessment_templates WHERE uuid = ? FOR UPDATE', [$uuid]);
            if ($old === null) {
                throw HttpException::notFound();
            }
            if ($old['status'] !== 'ACTIF') {
                throw new ValidationException(['template' => 'Seule la version active peut être modifiée.']);
            }
            $this->db->update('assessment_templates', ['status' => 'RETIRE', 'active_key' => null], ['id' => $old['id']]);
            return $this->insert($actor, $old['name'], $specialty, $items, (int) $old['version'] + 1, (int) $old['id'], 'template.versioned', $request);
        });
    }

    public function retire(Actor $actor, string $uuid, Request $request): void
    {
        $t = $this->find($uuid);
        if ($t['status'] !== 'ACTIF') {
            throw new ValidationException(['template' => 'Modèle déjà retiré.']);
        }
        $this->db->update('assessment_templates', ['status' => 'RETIRE', 'active_key' => null], ['id' => $t['id']]);
        $this->audit->log('template.retired', $actor->id, 'assessment_template', $uuid, null, ['name' => $t['name'], 'version' => (int) $t['version']], null, $request);
    }

    /** @param array<string,mixed> $in @return array{0:string,1:?string,2:list<array<string,mixed>>} */
    private function validate(array $in, bool $needName = true): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        if ($needName && ($name === '' || mb_strlen($name) > 120)) {
            $errors['name'] = 'Nom obligatoire (120 caractères maximum).';
        }
        $specialty = (string) ($in['specialty'] ?? '');
        if ($specialty !== '' && !isset(TherapyService::SPECIALTIES[$specialty])) {
            $errors['specialty'] = 'Spécialité invalide.';
        }
        $items = [];
        try {
            $items = self::parseItems((string) ($in['items'] ?? ''));
        } catch (ValidationException $e) {
            $errors += $e->errors;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [$name, $specialty === '' ? null : $specialty, $items];
    }

    /** @param list<array<string,mixed>> $items */
    private function insert(Actor $actor, string $name, ?string $specialty, array $items, int $version, ?int $supersedes, string $action, Request $request): string
    {
        $uuid = Uuid::v4();
        $this->db->insert('assessment_templates', [
            'uuid' => $uuid, 'name' => $name, 'specialty' => $specialty, 'version' => $version, 'status' => 'ACTIF',
            'items_json' => json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'created_by' => $actor->id,
            'created_at' => gmdate('Y-m-d H:i:s'), 'supersedes_id' => $supersedes, 'active_key' => 1,
        ]);
        $this->audit->log($action, $actor->id, 'assessment_template', $uuid, null, ['name' => $name, 'version' => $version, 'items' => count($items)], null, $request);
        return $uuid;
    }

    /**
     * Valide les réponses d'une grille.
     * @param list<array<string,mixed>> $items @param array<string,mixed> $answers @return array<string,string>
     */
    public static function validateAnswers(array $items, array $answers): array
    {
        $out = [];
        $errors = [];
        foreach ($items as $it) {
            $raw = $answers[$it['id']] ?? '';
            $val = is_string($raw) ? trim($raw) : '';
            if ($val === '') {
                continue;
            }
            if ($it['type'] === 'scale') {
                if (!preg_match('/^\d{1,2}$/', $val) || (int) $val < $it['min'] || (int) $val > $it['max']) {
                    $errors['answers'] = '« ' . $it['label'] . ' » : valeur entre ' . $it['min'] . ' et ' . $it['max'] . '.';
                }
            } elseif ($it['type'] === 'choice') {
                if (!in_array($val, $it['options'], true)) {
                    $errors['answers'] = '« ' . $it['label'] . ' » : choix invalide.';
                }
            } elseif (mb_strlen($val) > 1000) {
                $errors['answers'] = '« ' . $it['label'] . ' » : 1000 caractères maximum.';
            }
            $out[$it['id']] = $val;
        }
        if ($errors === [] && $out === []) {
            $errors['answers'] = 'Renseignez au moins un critère de la grille.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $out;
    }
}
