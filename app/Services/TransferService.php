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

/**
 * Transfert d'un enfant entre antennes : demandé depuis l'antenne d'origine, approuvé par l'antenne d'accueil
 * (jamais par le demandeur). L'historique est conservé ; les droits d'accès suivent automatiquement l'antenne.
 */
final class TransferService
{
    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly AntenneRepository $antennes,
        private readonly AuditLogger $audit,
    ) {
    }

    public function request(Actor $actor, string $childUuid, string $toAntenneUuid, string $reason, Request $request): string
    {
        $reason = trim($reason);
        return $this->db->transaction(function () use ($actor, $childUuid, $toAntenneUuid, $reason, $request): string {
            $child = $this->children->findByUuidInScope($childUuid, $actor->scope, true) ?? throw HttpException::notFound();
            $errors = [];
            $to = $this->antennes->findByUuidInScope($toAntenneUuid, Scope::all());
            if ($to === null || (int) $to['is_active'] !== 1) {
                $errors['to_antenne'] = 'Antenne de destination invalide.';
            } elseif ((int) $to['id'] === (int) $child['current_antenne_id']) {
                $errors['to_antenne'] = "L'enfant est déjà dans cette antenne.";
            }
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                $errors['reason'] = 'Un motif de 5 à 500 caractères est obligatoire (sans information de santé).';
            }
            if (!in_array($child['status'], ['ADMIS', 'INSCRIT'], true)) {
                $errors['child'] = 'Seul un enfant admis ou inscrit peut être transféré.';
            }
            if ($errors === [] && $this->db->value("SELECT COUNT(*) FROM child_transfers WHERE child_id = ? AND status = 'DEMANDE'", [$child['id']]) > 0) {
                $errors['child'] = 'Un transfert est déjà en attente pour cet enfant.';
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $uuid = Uuid::v4();
            $this->db->insert('child_transfers', [
                'uuid' => $uuid, 'child_id' => $child['id'], 'from_antenne_id' => $child['current_antenne_id'], 'to_antenne_id' => $to['id'],
                'reason' => $reason, 'status' => 'DEMANDE', 'pending_key' => 1, 'requested_by' => $actor->id, 'requested_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->audit->log('transfer.requested', $actor->id, 'child_transfer', $uuid, null, ['child' => $childUuid, 'to' => (int) $to['id']], (int) $child['current_antenne_id'], $request);
            return $uuid;
        });
    }

    /** Demandes en attente destinées au périmètre de l'acteur (identité minimale : matricule, nom, origine, motif). @return list<array<string,mixed>> */
    public function pendingForApproval(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('t.to_antenne_id');
        return $this->db->all(
            "SELECT t.uuid, t.reason, t.requested_at, t.requested_by, c.matricule, c.last_name, c.first_name, fa.name AS from_name, ta.name AS to_name, ur.display_name AS requester
             FROM child_transfers t JOIN children c ON c.id = t.child_id JOIN antennes fa ON fa.id = t.from_antenne_id
             JOIN antennes ta ON ta.id = t.to_antenne_id JOIN users ur ON ur.id = t.requested_by
             WHERE t.status = 'DEMANDE' AND $cond ORDER BY t.requested_at",
            $p
        );
    }

    /** Demandes sortantes de l'acteur (pour annulation). @return list<array<string,mixed>> */
    public function pendingFromScope(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('t.from_antenne_id');
        return $this->db->all(
            "SELECT t.uuid, t.reason, t.requested_at, c.matricule, c.last_name, c.first_name, fa.name AS from_name, ta.name AS to_name
             FROM child_transfers t JOIN children c ON c.id = t.child_id JOIN antennes fa ON fa.id = t.from_antenne_id JOIN antennes ta ON ta.id = t.to_antenne_id
             WHERE t.status = 'DEMANDE' AND $cond ORDER BY t.requested_at",
            $p
        );
    }

    public function approve(Actor $actor, string $transferUuid, string $note, Request $request): void
    {
        $stale = false;
        $this->db->transaction(function () use ($actor, $transferUuid, $note, $request, &$stale): void {
            $t = $this->db->one("SELECT * FROM child_transfers WHERE uuid = ? FOR UPDATE", [$transferUuid]);
            // Seul l'approbateur de l'antenne d'accueil voit cette demande ; sinon 404 (pas de fuite d'existence).
            if ($t === null || !$actor->scope->allows((int) $t['to_antenne_id'])) {
                throw HttpException::notFound();
            }
            if ($t['status'] !== 'DEMANDE') {
                throw new ValidationException(['transfer' => 'Cette demande n\'est plus en attente.']);
            }
            if ((int) $t['requested_by'] === $actor->id) {
                throw new HttpException(403, 'Le demandeur ne peut pas approuver son propre transfert.');
            }
            $this->db->one('SELECT id FROM children WHERE id = ? FOR UPDATE', [$t['child_id']]);
            $child = $this->children->findById((int) $t['child_id']);
            if ($child === null || (int) $child['current_antenne_id'] !== (int) $t['from_antenne_id']) {
                $this->db->update('child_transfers', ['status' => 'ANNULE', 'pending_key' => null, 'decided_by' => $actor->id, 'decided_at' => gmdate('Y-m-d H:i:s'), 'decision_note' => 'Annulé automatiquement : situation de l\'enfant modifiée.'], ['id' => $t['id']]);
                $stale = true; // l'annulation est validée ; l'erreur est levée après le commit
                return;
            }
            if ((int) $this->db->value("SELECT COUNT(*) FROM boarding_admissions WHERE child_id = ? AND status = 'ACTIVE'", [$child['id']]) > 0) {
                throw new ValidationException(['transfer' => 'L\'enfant est admis à l\'internat : clôturer d\'abord son admission à l\'internat.']);
            }
            $now = gmdate('Y-m-d H:i:s');
            $today = gmdate('Y-m-d');
            $note = mb_substr(trim($note), 0, 500);
            $this->db->update('children', ['current_antenne_id' => $t['to_antenne_id'], 'updated_at' => $now], ['id' => $child['id']]);
            // Les inscriptions actives suivent l'enfant : clôture côté origine, réouverture côté accueil (même année, sans classe).
            foreach ($this->db->all("SELECT * FROM enrollments WHERE child_id = ? AND status = 'ACTIVE' FOR UPDATE", [$child['id']]) as $e) {
                $this->db->update('enrollments', ['status' => 'ENDED', 'active_key' => null, 'end_date' => $today], ['id' => $e['id']]);
                $this->db->insert('enrollments', [
                    'uuid' => Uuid::v4(), 'child_id' => $child['id'], 'school_year_id' => $e['school_year_id'], 'antenne_id' => $t['to_antenne_id'],
                    'class_group_id' => null, 'kind' => $e['kind'], 'status' => 'ACTIVE', 'active_key' => 1, 'start_date' => $today,
                    'created_by' => $actor->id, 'created_at' => $now,
                ]);
            }
            $this->db->update('child_transfers', ['status' => 'APPROUVE', 'pending_key' => null, 'decided_by' => $actor->id, 'decided_at' => $now, 'decision_note' => $note ?: null], ['id' => $t['id']]);
            $this->audit->log('transfer.approved', $actor->id, 'child_transfer', $transferUuid, ['antenne_id' => (int) $t['from_antenne_id']], ['antenne_id' => (int) $t['to_antenne_id']], (int) $t['to_antenne_id'], $request);
        });
        if ($stale) {
            throw new ValidationException(['transfer' => 'La situation de l\'enfant a changé : la demande a été annulée.']);
        }
    }

    /** Refus (antenne d'accueil) ou annulation (antenne d'origine / demandeur). */
    public function reject(Actor $actor, string $transferUuid, string $note, bool $cancel, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $transferUuid, $note, $cancel, $request): void {
            $t = $this->db->one('SELECT * FROM child_transfers WHERE uuid = ? FOR UPDATE', [$transferUuid]);
            $side = $cancel ? 'from_antenne_id' : 'to_antenne_id';
            if ($t === null || !$actor->scope->allows((int) $t[$side])) {
                throw HttpException::notFound();
            }
            if ($t['status'] !== 'DEMANDE') {
                throw new ValidationException(['transfer' => 'Cette demande n\'est plus en attente.']);
            }
            $note = trim($note);
            if (!$cancel && mb_strlen($note) < 5) {
                throw new ValidationException(['note' => 'Un motif de refus (5 caractères minimum) est obligatoire.']);
            }
            $this->db->update('child_transfers', [
                'status' => $cancel ? 'ANNULE' : 'REFUSE', 'pending_key' => null, 'decided_by' => $actor->id,
                'decided_at' => gmdate('Y-m-d H:i:s'), 'decision_note' => mb_substr($note, 0, 500) ?: null,
            ], ['id' => $t['id']]);
            $this->audit->log($cancel ? 'transfer.cancelled' : 'transfer.rejected', $actor->id, 'child_transfer', $transferUuid, null, null, (int) $t[$side], $request);
        });
    }
}
