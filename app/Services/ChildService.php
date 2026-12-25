<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Repositories\ChildRepository;
use App\Validators\Validator;

final class ChildService
{
    public const STATUSES = [
        'PREINSCRIT' => 'Préinscrit', 'EN_EVALUATION' => 'En évaluation', 'LISTE_ATTENTE' => "Liste d'attente", 'ADMIS' => 'Admis',
        'REFUSE' => 'Refusé', 'INSCRIT' => 'Inscrit', 'SORTI' => 'Sorti', 'ARCHIVE' => 'Archivé',
    ];

    /** Transitions manuelles autorisées (INSCRIT s'obtient uniquement par inscription). */
    private const TRANSITIONS = [
        'PREINSCRIT' => ['EN_EVALUATION', 'LISTE_ATTENTE', 'REFUSE'],
        'EN_EVALUATION' => ['ADMIS', 'LISTE_ATTENTE', 'REFUSE'],
        'LISTE_ATTENTE' => ['EN_EVALUATION', 'ADMIS', 'REFUSE'],
        'ADMIS' => ['LISTE_ATTENTE', 'REFUSE'],
        'REFUSE' => ['PREINSCRIT', 'ARCHIVE'],
        'INSCRIT' => ['SORTI'],
        'SORTI' => ['ARCHIVE'],
        'ARCHIVE' => [],
    ];
    private const REASON_REQUIRED = ['REFUSE', 'SORTI', 'LISTE_ATTENTE', 'PREINSCRIT'];

    private const MATRICULE_PREFIX = 'CESPSY-MEPS25-CR';

    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly AntenneRepository $antennes,
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return list<string> */
    public static function allowedTransitions(string $from): array
    {
        return self::TRANSITIONS[$from] ?? [];
    }

    /** @param array<string,mixed> $in @return array<string,mixed> */
    private function validateIdentity(array $in, ?int $excludeId): array
    {
        $errors = Validator::validate($in, [
            'last_name' => 'required|max:100', 'first_name' => 'required|max:100', 'birth_date' => 'required|date',
            'sex' => 'required|in:M,F', 'birth_place' => 'max:120', 'nationality' => 'max:80', 'languages' => 'max:190', 'address' => 'max:255',
        ], ['last_name' => 'Nom', 'first_name' => 'Prénoms', 'birth_date' => 'Date de naissance', 'sex' => 'Sexe',
            'birth_place' => 'Lieu de naissance', 'nationality' => 'Nationalité', 'languages' => 'Langues', 'address' => 'Adresse']);
        $birth = trim((string) ($in['birth_date'] ?? ''));
        if (!isset($errors['birth_date']) && $birth !== '') {
            if ($birth > gmdate('Y-m-d')) {
                $errors['birth_date'] = 'La date de naissance ne peut pas être dans le futur.';
            } elseif ($birth < gmdate('Y-m-d', strtotime('-30 years'))) {
                $errors['birth_date'] = 'Date de naissance improbable (plus de 30 ans) : vérifiez la saisie.';
            }
        }
        if ($errors === [] && $this->children->identityExists((string) $in['last_name'], (string) $in['first_name'], $birth, $excludeId)) {
            // Message volontairement générique : ne révèle ni l'antenne ni le dossier concerné.
            $errors['last_name'] = 'Un dossier avec la même identité existe déjà. Contactez la direction.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $clean = static fn (string $k): ?string => (($v = trim((string) ($in[$k] ?? ''))) === '') ? null : $v;
        return [
            'last_name' => mb_strtoupper(trim((string) $in['last_name'])), 'first_name' => trim((string) $in['first_name']),
            'birth_date' => $birth, 'sex' => (string) $in['sex'], 'birth_place' => $clean('birth_place'),
            'nationality' => $clean('nationality'), 'languages' => $clean('languages'), 'address' => $clean('address'),
        ];
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $errors = [];
        $antenne = is_string($in['antenne'] ?? null) ? $this->antennes->findByUuidInScope($in['antenne'], $actor->scope) : null;
        if ($antenne === null || (int) $antenne['is_active'] !== 1) {
            $errors['antenne'] = 'Antenne invalide ou hors de votre périmètre.';
        }
        try {
            $data = $this->validateIdentity($in, null);
        } catch (ValidationException $e) {
            throw new ValidationException($errors + $e->errors);
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $data, $antenne, $uuid, $request): void {
            $now = gmdate('Y-m-d H:i:s');
            // préfixe identique pour tous les enfants (décision de la direction) ; numéro continu, sans remise à zéro annuelle
            $matricule = sprintf('%s%04d', self::MATRICULE_PREFIX, $this->sequences->next('matricule-cespsy', 0));
            $id = $this->db->insert('children', $data + [
                'uuid' => $uuid, 'matricule' => $matricule, 'status' => 'PREINSCRIT', 'current_antenne_id' => $antenne['id'],
                'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->db->insert('child_status_history', ['child_id' => $id, 'from_status' => null, 'to_status' => 'PREINSCRIT', 'reason' => 'Création du dossier', 'decided_by' => $actor->id, 'decided_at' => $now]);
            $this->audit->log('child.created', $actor->id, 'child', $uuid, null, ['matricule' => $matricule, 'antenne_id' => (int) $antenne['id']], (int) $antenne['id'], $request);
        });
        return $uuid;
    }

    /** @param array<string,mixed> $in */
    public function update(Actor $actor, string $uuid, array $in, Request $request): void
    {
        $child = $this->children->findByUuidInScope($uuid, $actor->scope) ?? throw HttpException::notFound();
        $data = $this->validateIdentity($in, (int) $child['id']);
        $this->db->update('children', $data + ['updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $child['id']]);
        $this->audit->log('child.updated', $actor->id, 'child', $uuid, array_intersect_key($child, $data), $data, (int) $child['current_antenne_id'], $request);
    }

    public function changeStatus(Actor $actor, string $uuid, string $to, string $reason, Request $request): void
    {
        $reason = trim($reason);
        $this->db->transaction(function () use ($actor, $uuid, $to, $reason, $request): void {
            $child = $this->children->findByUuidInScope($uuid, $actor->scope, true) ?? throw HttpException::notFound();
            if (!in_array($to, self::allowedTransitions($child['status']), true)) {
                throw new ValidationException(['status' => 'Ce changement de statut n\'est pas autorisé depuis « ' . (self::STATUSES[$child['status']] ?? $child['status']) . ' ».']);
            }
            if (in_array($to, self::REASON_REQUIRED, true) && mb_strlen($reason) < 5) {
                throw new ValidationException(['reason' => 'Un motif (5 caractères minimum) est obligatoire pour ce changement.']);
            }
            if (mb_strlen($reason) > 500) {
                throw new ValidationException(['reason' => 'Motif trop long (500 caractères maximum).']);
            }
            $now = gmdate('Y-m-d H:i:s');
            if ($to === 'SORTI') {
                $this->db->execute("UPDATE enrollments SET status = 'ENDED', active_key = NULL, end_date = ? WHERE child_id = ? AND status = 'ACTIVE'", [gmdate('Y-m-d'), $child['id']]);
            }
            $this->db->update('children', ['status' => $to, 'updated_at' => $now], ['id' => $child['id']]);
            $this->db->insert('child_status_history', ['child_id' => $child['id'], 'from_status' => $child['status'], 'to_status' => $to, 'reason' => $reason ?: null, 'decided_by' => $actor->id, 'decided_at' => $now]);
            $this->audit->log('child.status_changed', $actor->id, 'child', $uuid, ['status' => $child['status']], ['status' => $to], (int) $child['current_antenne_id'], $request);
        });
    }

    /** Inscription (ou réinscription) pour une année scolaire. */
    public function enroll(Actor $actor, string $uuid, string $schoolYearUuid, ?string $groupUuid, Request $request): string
    {
        return $this->db->transaction(function () use ($actor, $uuid, $schoolYearUuid, $groupUuid, $request): string {
            $child = $this->children->findByUuidInScope($uuid, $actor->scope, true) ?? throw HttpException::notFound();
            if (!in_array($child['status'], ['ADMIS', 'INSCRIT', 'SORTI'], true)) {
                throw new ValidationException(['school_year' => 'Seul un enfant admis, inscrit ou sorti peut être (ré)inscrit.']);
            }
            $year = $this->db->one('SELECT * FROM school_years WHERE uuid = ?', [$schoolYearUuid]);
            if ($year === null) {
                throw new ValidationException(['school_year' => 'Année scolaire invalide.']);
            }
            $groupId = null;
            if ($groupUuid !== null && $groupUuid !== '') {
                $g = $this->db->one('SELECT * FROM classes_groups WHERE uuid = ?', [$groupUuid]);
                if ($g === null || (int) $g['antenne_id'] !== (int) $child['current_antenne_id'] || (int) $g['school_year_id'] !== (int) $year['id'] || !$g['is_active']) {
                    throw new ValidationException(['group' => 'Classe/groupe invalide pour cette antenne et cette année.']);
                }
                $groupId = (int) $g['id'];
            }
            if ($this->db->value("SELECT COUNT(*) FROM enrollments WHERE child_id = ? AND school_year_id = ? AND status = 'ACTIVE'", [$child['id'], $year['id']]) > 0) {
                throw new ValidationException(['school_year' => 'Cet enfant est déjà inscrit pour cette année scolaire.']);
            }
            $previous = (int) $this->db->value('SELECT COUNT(*) FROM enrollments WHERE child_id = ?', [$child['id']]);
            $eUuid = Uuid::v4();
            $now = gmdate('Y-m-d H:i:s');
            $this->db->insert('enrollments', [
                'uuid' => $eUuid, 'child_id' => $child['id'], 'school_year_id' => $year['id'], 'antenne_id' => $child['current_antenne_id'],
                'class_group_id' => $groupId, 'kind' => $previous === 0 ? 'INSCRIPTION' : 'REINSCRIPTION', 'status' => 'ACTIVE', 'active_key' => 1,
                'start_date' => gmdate('Y-m-d'), 'created_by' => $actor->id, 'created_at' => $now,
            ]);
            if ($child['status'] !== 'INSCRIT') {
                $this->db->update('children', ['status' => 'INSCRIT', 'updated_at' => $now], ['id' => $child['id']]);
                $this->db->insert('child_status_history', ['child_id' => $child['id'], 'from_status' => $child['status'], 'to_status' => 'INSCRIT',
                    'reason' => ($previous === 0 ? 'Inscription ' : 'Réinscription ') . $year['label'], 'decided_by' => $actor->id, 'decided_at' => $now]);
            }
            $this->audit->log('child.enrolled', $actor->id, 'child', $uuid, null, ['school_year' => $year['label'], 'enrollment' => $eUuid], (int) $child['current_antenne_id'], $request);
            return $eUuid;
        });
    }
}
