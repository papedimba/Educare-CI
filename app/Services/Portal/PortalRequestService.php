<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;

/** Demandes du parent (rendez-vous, attestation, changement de coordonnées, justification d'absence) avec suivi de statut. Aucune n'agit seule : le personnel traite. */
final class PortalRequestService
{
    public const KINDS = ['RDV' => 'Demande de rendez-vous', 'ATTESTATION' => 'Attestation', 'COORDONNEES' => 'Changement de coordonnées', 'ABSENCE' => "Justification d'absence", 'FRATRIE' => "Préinscription d'un autre enfant"];
    public const STATUSES = ['RECUE' => 'Reçue', 'EN_COURS' => 'En cours', 'TRAITEE' => 'Traitée', 'REFUSEE' => 'Refusée'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string,mixed> $link @param array<string,mixed> $in */
    public static function permissionFor(string $kind): string
    {
        return $kind === 'RDV' ? 'portal.appointments.request' : 'portal.requests.create';
    }

    /** @return list<array<string,mixed>> */
    public function listFor(array $link): array
    {
        $rows = $this->db->all(
            'SELECT uuid, kind, subject, preferred_at, status, response_enc, created_at, handled_at FROM portal_requests WHERE child_id = ? AND guardian_id = ? ORDER BY id DESC LIMIT 50',
            [$link['child_id'], $link['guardian']['id']]
        );
        foreach ($rows as &$r) {
            $r['response'] = $r['response_enc'] === null ? '' : $this->open((string) $r['response_enc']);
            unset($r['response_enc']);
        }
        return $rows;
    }

    /** @param array<string,mixed> $link @param array<string,mixed> $in */
    public function create(array $link, int $userId, array $in, Request $request): string
    {
        $kind = (string) ($in['kind'] ?? '');
        if (!isset(self::KINDS[$kind])) {
            throw new ValidationException(['kind' => 'Type de demande invalide.']);
        }
        if (empty($link['perms'][self::permissionFor($kind)])) {
            throw HttpException::forbidden();
        }
        if ($kind === 'FRATRIE') {
            $in = $this->siblingRequest($link, $in);
        }
        $subject = trim((string) ($in['subject'] ?? ''));
        $message = trim((string) ($in['message'] ?? ''));
        $preferred = trim((string) ($in['preferred_at'] ?? ''));
        $errors = [];
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 160) {
            $errors['subject'] = 'Objet de 3 à 160 caractères.';
        }
        if ($message === '' || mb_strlen($message) > 3000) {
            $errors['message'] = 'Message de 1 à 3000 caractères.';
        }
        if (mb_strlen($preferred) > 60) {
            $errors['preferred_at'] = 'Précision trop longue.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('portal_requests', [
            'uuid' => $uuid, 'child_id' => $link['child_id'], 'guardian_id' => $link['guardian']['id'], 'kind' => $kind, 'subject' => $subject,
            'message_enc' => $this->crypto->encrypt($message, MessagingService::PURPOSE), 'preferred_at' => $preferred === '' ? null : $preferred,
            'status' => 'RECUE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('portal.request_created', $userId, 'portal_request', $uuid, null, ['kind' => $kind], (int) $link['current_antenne_id'], $request);
        return $uuid;
    }

    /**
     * Préinscription d'un autre enfant : champs dédiés mis au format d'une demande ordinaire. Aucun dossier n'est créé :
     * le personnel crée la fiche après examen puis rattache ce responsable. @return array<string,string>
     */
    private function siblingRequest(array $link, array $in): array
    {
        $first = trim((string) ($in['child_first_name'] ?? ''));
        $last = trim((string) ($in['child_last_name'] ?? ''));
        $born = trim((string) ($in['child_birth_date'] ?? ''));
        $need = trim((string) ($in['child_need'] ?? ''));
        $errors = [];
        foreach (['child_first_name' => [$first, 'Prénoms'], 'child_last_name' => [$last, 'Nom']] as $k => [$v, $label]) {
            if (mb_strlen($v) < 2 || mb_strlen($v) > 60) {
                $errors[$k] = "$label de l'enfant : 2 à 60 caractères.";
            }
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $born);
        if ($date === false || $date->format('Y-m-d') !== $born || $born > gmdate('Y-m-d') || $born < gmdate('Y-m-d', strtotime('-25 years'))) {
            $errors['child_birth_date'] = 'Date de naissance de l\'enfant invalide.';
        }
        if (mb_strlen($need) > 1000) {
            $errors['child_need'] = 'Besoin : 1000 caractères au plus.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $subject = 'Préinscription : ' . mb_strtoupper($last) . ' ' . $first;
        if ($this->db->value("SELECT COUNT(*) FROM portal_requests WHERE guardian_id = ? AND kind = 'FRATRIE' AND subject = ? AND status IN ('RECUE','EN_COURS')", [$link['guardian']['id'], $subject]) > 0) {
            throw new ValidationException(['child_last_name' => 'Une demande est déjà en cours pour cet enfant.']);
        }
        $message = 'Enfant à préinscrire : ' . mb_strtoupper($last) . ' ' . $first . "\nNé(e) le : " . $date->format('d/m/Y') . ($need === '' ? '' : "\nBesoin principal : " . $need);
        return ['subject' => $subject, 'message' => $message, 'preferred_at' => ''];
    }

    // ---- côté établissement ----

    /** @return list<array<string,mixed>> */
    public function inbox(Actor $actor, ?string $status = null): array
    {
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        $extra = '';
        if ($status !== null && isset(self::STATUSES[$status])) {
            $extra = ' AND r.status = ?';
            $p[] = $status;
        }
        return $this->db->all(
            "SELECT r.uuid, r.kind, r.subject, r.status, r.created_at, c.first_name, c.last_name, c.matricule, g.first_name AS g_first, g.last_name AS g_last
             FROM portal_requests r JOIN children c ON c.id = r.child_id JOIN guardians g ON g.id = r.guardian_id
             WHERE $cond$extra ORDER BY (r.status IN ('RECUE','EN_COURS')) DESC, r.created_at DESC LIMIT 100",
            $p
        );
    }

    /** @return array<string,mixed> */
    public function showForStaff(Actor $actor, string $uuid): array
    {
        $r = $this->db->one(
            'SELECT r.*, c.uuid AS child_uuid, c.first_name, c.last_name, c.matricule, c.current_antenne_id, g.first_name AS g_first, g.last_name AS g_last, g.phone
             FROM portal_requests r JOIN children c ON c.id = r.child_id JOIN guardians g ON g.id = r.guardian_id WHERE r.uuid = ?',
            [$uuid]
        );
        if ($r === null || !$actor->scope->allows((int) $r['current_antenne_id'])) {
            throw HttpException::notFound();
        }
        $r['message'] = $this->open((string) $r['message_enc']);
        $r['response'] = $r['response_enc'] === null ? '' : $this->open((string) $r['response_enc']);
        unset($r['message_enc'], $r['response_enc']);
        return $r;
    }

    public function handle(Actor $actor, string $uuid, string $status, string $response, Request $request): void
    {
        $r = $this->showForStaff($actor, $uuid);
        $response = trim($response);
        if (!isset(self::STATUSES[$status]) || $status === 'RECUE') {
            throw new ValidationException(['status' => 'Statut invalide.']);
        }
        if (in_array($status, ['TRAITEE', 'REFUSEE'], true) && (mb_strlen($response) < 3 || mb_strlen($response) > 2000)) {
            throw new ValidationException(['response' => 'Une réponse de 3 à 2000 caractères est obligatoire pour clore la demande.']);
        }
        if (in_array($r['status'], ['TRAITEE', 'REFUSEE'], true)) {
            throw new ValidationException(['status' => 'Cette demande est déjà close.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('portal_requests', [
            'status' => $status, 'response_enc' => $response === '' ? null : $this->crypto->encrypt($response, MessagingService::PURPOSE),
            'handled_by' => $actor->id, 'handled_at' => $now, 'updated_at' => $now,
        ], ['id' => $r['id']]);
        $this->audit->log('portal.request_handled', $actor->id, 'portal_request', $uuid, ['status' => $r['status']], ['status' => $status], (int) $r['current_antenne_id'], $request);
        $this->notifications->notifyGuardiansOfChild((int) $r['child_id'], 'Mise à jour de votre demande', 'Une de vos demandes a été mise à jour dans votre espace parent.', '/portal/children/' . $r['child_uuid'] . '/requests', null, (int) $r['guardian_id']);
    }

    private function open(string $enc): string
    {
        try {
            return $this->crypto->decrypt($enc, MessagingService::PURPOSE);
        } catch (\Throwable) {
            return '(illisible)';
        }
    }
}
