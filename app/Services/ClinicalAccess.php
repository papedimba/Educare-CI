<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\HttpException;
use App\Repositories\ChildRepository;

/**
 * Politique d'accès au dossier de suivi. Un accès exige TOUJOURS : périmètre d'antenne + (équipe de prise en charge
 * OU supervision OU accès exceptionnel actif). Hors de ces cas : indiscernable d'un dossier inexistant (404).
 */
final class ClinicalAccess
{
    public const MODE_TEAM = 'team';
    public const MODE_SUPERVISE = 'supervise';
    public const MODE_BREAKGLASS = 'breakglass';

    /** Types lisibles avec clinical.view seul. */
    public const KINDS_BASE = ['OBSERVATION', 'ABC'];
    /** Types réservés à clinical.assess (ou supervision en lecture). */
    public const KINDS_ASSESS = ['EVALUATION', 'BILAN', 'SEANCE'];
    public const KIND_LABELS = [
        'OBSERVATION' => 'Observation', 'ABC' => 'Événement comportemental (ABC)', 'EVALUATION' => 'Évaluation',
        'BILAN' => 'Bilan', 'SEANCE' => 'Compte rendu de séance', 'MEDICAL' => 'Donnée médicale',
    ];

    public function __construct(private readonly Database $db, private readonly ChildRepository $children)
    {
    }

    public function isTeamMember(int $userId, int $childId): bool
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM child_care_team WHERE child_id = ? AND user_id = ? AND valid_to IS NULL', [$childId, $userId]) > 0;
    }

    public function hasBreakGlass(int $userId, int $childId): bool
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM break_glass_grants WHERE user_id = ? AND child_id = ? AND expires_at > ?', [$userId, $childId, gmdate('Y-m-d H:i:s')]) > 0;
    }

    /** @param array<string,mixed> $child @return string|null mode d'accès ou null */
    public function modeFor(Actor $a, array $child): ?string
    {
        if (!$a->scope->allows((int) $child['current_antenne_id'])) {
            return null;
        }
        $cid = (int) $child['id'];
        if ($a->can('clinical.view') && $this->isTeamMember($a->id, $cid)) {
            return self::MODE_TEAM;
        }
        if ($a->can('clinical.supervise')) {
            return self::MODE_SUPERVISE;
        }
        if (($a->can('clinical.view') || $a->can('clinical.medical.view')) && $this->hasBreakGlass($a->id, $cid)) {
            return self::MODE_BREAKGLASS;
        }
        return null;
    }

    /** @return array{child:array<string,mixed>,mode:string} @throws HttpException 404 */
    public function enter(Actor $a, string $childUuid): array
    {
        $child = $this->children->findByUuidInScope($childUuid, $a->scope) ?? throw HttpException::notFound();
        $mode = $this->modeFor($a, $child) ?? throw HttpException::notFound();
        return ['child' => $child, 'mode' => $mode];
    }

    /** Entrée réservée aux membres de l'équipe (écriture). @return array<string,mixed> l'enfant */
    public function enterAsTeam(Actor $a, string $childUuid): array
    {
        $ctx = $this->enter($a, $childUuid);
        if ($ctx['mode'] !== self::MODE_TEAM) {
            throw HttpException::forbidden();
        }
        return $ctx['child'];
    }

    /** @return list<string> types lisibles (hors médical) */
    public function readableKinds(Actor $a, string $mode): array
    {
        return match ($mode) {
            self::MODE_TEAM => $a->can('clinical.assess') ? [...self::KINDS_BASE, ...self::KINDS_ASSESS] : self::KINDS_BASE,
            self::MODE_SUPERVISE => [...self::KINDS_BASE, ...self::KINDS_ASSESS],
            self::MODE_BREAKGLASS => self::KINDS_BASE,
            default => [],
        };
    }

    public function canReadMedical(Actor $a, string $mode): bool
    {
        return $a->can('clinical.medical.view');
    }

    /** Écriture autorisée pour ce type ? (l'appelant a déjà vérifié le mode « team »). */
    public function canWriteKind(Actor $a, string $kind): bool
    {
        return match ($kind) {
            'OBSERVATION', 'ABC' => $a->can('clinical.create'),
            'EVALUATION', 'BILAN', 'SEANCE' => $a->can('clinical.create') && $a->can('clinical.assess'),
            'MEDICAL' => $a->can('clinical.medical.write'),
            default => false,
        };
    }

    /** @param array<string,mixed> $rec */
    public function canReadRecord(Actor $a, string $mode, array $rec): bool
    {
        if ($rec['deleted_at'] !== null) {
            return false;
        }
        if ($rec['status'] === 'BROUILLON' && (int) $rec['author_id'] !== $a->id) {
            return false; // un brouillon n'est visible que de son auteur
        }
        if ($rec['status'] === 'SOUMIS' && (int) $rec['author_id'] !== $a->id && !$a->can('clinical.review')) {
            return false; // en relecture : auteur et relecteurs seulement
        }
        if ($rec['visibility'] === 'PRIVATE' && (int) $rec['author_id'] !== $a->id) {
            return false; // note privée : auteur uniquement, jamais la direction
        }
        if ($rec['kind'] === 'MEDICAL') {
            return $this->canReadMedical($a, $mode);
        }
        return in_array($rec['kind'], $this->readableKinds($a, $mode), true);
    }

    /** Journal des consultations sensibles. */
    public function logAccess(Actor $a, int $childId, string $resource, ?string $purpose, ?string $ip): void
    {
        $this->db->insert('access_logs', [
            'user_id' => $a->id, 'child_id' => $childId, 'resource' => $resource,
            'purpose' => $purpose === null ? null : mb_substr($purpose, 0, 255), 'ip' => $ip, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
