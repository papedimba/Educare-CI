<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Crypto;
use App\Core\Database;
use App\Services\SchoolService;
use App\Core\Request;
use App\Exceptions\HttpException;
use App\Services\DocumentService;

/**
 * Consultation parent en LECTURE SEULE. Chaque méthode reçoit le lien déjà vérifié par PortalAccess::link() avec le droit requis ;
 * les requêtes filtrent en plus sur la règle de visibilité de l'information (PARENT / GUARDIAN_SHARED / publié), jamais sur l'interface.
 */
final class PortalService
{
    public const DOC_TTL = 300;

    public function __construct(private readonly Database $db, private readonly Crypto $crypto, private readonly DocumentService $documents)
    {
    }

    /** @param array<string,mixed> $link @return list<array<string,mixed>> */
    public function attendance(array $link): array
    {
        return $this->db->all(
            'SELECT s.att_date, a.status, a.minutes_late FROM attendances a JOIN attendance_sessions s ON s.id = a.session_id
             WHERE a.child_id = ? ORDER BY s.att_date DESC LIMIT 60',
            [$link['child_id']]
        );
    }

    /** Les synthèses d'équipe et rendez-vous administratifs internes ne sont jamais montrés ; la note interne jamais. @return list<array<string,mixed>> */
    public function appointments(array $link): array
    {
        return $this->db->all(
            "SELECT uuid, kind, starts_at, ends_at, status FROM appointments
             WHERE child_id = ? AND kind IN ('REUNION_PARENTS','BILAN') AND status IN ('DEMANDE','CONFIRME','REALISE') ORDER BY starts_at DESC LIMIT 50",
            [$link['child_id']]
        );
    }

    /** Suivis explicitement partagés (visibilité PARENT), validés, jamais médicaux (contrainte SQL + filtre). @return list<array<string,mixed>> */
    public function followups(array $link, int $userId, Request $request): array
    {
        $rows = $this->db->all(
            "SELECT r.uuid, r.kind, r.occurred_at, r.shared_at, r.content_enc,
                    (SELECT COUNT(*) FROM record_reads d WHERE d.record_id = r.id AND d.guardian_id = ?) AS is_read
             FROM clinical_records r
             WHERE r.child_id = ? AND r.visibility = 'PARENT' AND r.status = 'VALIDE' AND r.kind <> 'MEDICAL' AND r.deleted_at IS NULL ORDER BY r.occurred_at DESC LIMIT 50",
            [$link['guardian']['id'], $link['child_id']]
        );
        foreach ($rows as &$r) {
            $c = $this->openJson((string) $r['content_enc'], 'clinical');
            $r['title'] = is_string($c['title'] ?? null) ? $c['title'] : '';
            $r['text'] = is_string($c['text'] ?? null) ? $c['text'] : '';
            unset($r['content_enc']);
        }
        $this->log($userId, (int) $link['child_id'], 'portal.followups', $request);
        return $rows;
    }

    /** Bulletins validés ET publiés. @return list<array<string,mixed>> */
    public function reportCards(array $link, int $userId, Request $request): array
    {
        $rows = $this->db->all(
            "SELECT rc.uuid, rc.period, rc.published_at, rc.appreciation_enc, rc.class_group_id, sy.label AS year_label
             FROM report_cards rc JOIN school_years sy ON sy.id = rc.school_year_id
             WHERE rc.child_id = ? AND rc.status = 'VALIDE' AND rc.published_at IS NOT NULL ORDER BY rc.published_at DESC LIMIT 30",
            [$link['child_id']]
        );
        foreach ($rows as &$r) {
            $r['appreciation'] = $r['appreciation_enc'] === null ? '' : (string) ($this->decryptText((string) $r['appreciation_enc'], 'school'));
            // Notes de CET enfant seulement, pour la classe et la période du bulletin publié (verrouillées depuis sa validation).
            $grades = $this->db->all(
                'SELECT subject, score_x100, max_x100, comment_enc FROM school_grades WHERE child_id = ? AND class_group_id = ? AND period = ? ORDER BY subject',
                [$link['child_id'], $r['class_group_id'], $r['period']]
            );
            $r['grades'] = array_map(fn (array $g): array => [
                'subject' => (string) $g['subject'],
                'score' => SchoolService::formatScore($g['score_x100'] === null ? null : (int) $g['score_x100']),
                'comment' => $g['comment_enc'] === null ? '' : (string) $this->decryptText((string) $g['comment_enc'], 'school'),
            ], $grades);
            $r['average'] = SchoolService::formatScore(SchoolService::average($grades));
            $r['period_label'] = SchoolService::PERIODS[$r['period']] ?? $r['period'];
            unset($r['appreciation_enc'], $r['class_group_id']);
        }
        $this->log($userId, (int) $link['child_id'], 'portal.reportcards', $request);
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    public function documents(array $link): array
    {
        return $this->db->all(
            "SELECT uuid, category, title, original_name, mime, size_bytes, created_at FROM documents
             WHERE owner_type = 'child' AND owner_id = ? AND visibility = 'GUARDIAN_SHARED' AND deleted_at IS NULL ORDER BY id DESC LIMIT 100",
            [$link['child_id']]
        );
    }

    /** Factures émises dont le payeur EST ce responsable et qui concernent cet enfant. @return list<array<string,mixed>> */
    public function invoices(array $link): array
    {
        return $this->db->all(
            "SELECT i.uuid, i.number, i.kind, i.issue_date, i.due_date, i.total, i.paid_total, i.credited_total
             FROM invoices i JOIN payers p ON p.id = i.payer_id
             WHERE p.guardian_id = ? AND i.status = 'EMISE'
               AND EXISTS (SELECT 1 FROM invoice_lines l WHERE l.invoice_id = i.id AND l.child_id = ?)
             ORDER BY i.issue_date DESC, i.id DESC LIMIT 100",
            [$link['guardian']['id'], $link['child_id']]
        );
    }

    /** Encaissements confirmés du responsable avec numéro de reçu. @return list<array<string,mixed>> */
    public function receipts(array $link): array
    {
        return $this->db->all(
            "SELECT pay.uuid, pay.receipt_no, pay.amount, pay.method, pay.received_at FROM payments pay JOIN payers p ON p.id = pay.payer_id
             WHERE p.guardian_id = ? AND pay.status = 'CONFIRME' AND pay.receipt_no IS NOT NULL
               AND EXISTS (SELECT 1 FROM payment_allocations pa JOIN invoice_lines l ON l.invoice_id = pa.invoice_id WHERE pa.payment_id = pay.id AND l.child_id = ?)
             ORDER BY pay.received_at DESC LIMIT 100",
            [$link['guardian']['id'], $link['child_id']]
        );
    }

    /** @return array{unread:int} */
    public function summary(array $link): array
    {
        $perms = $link['perms'] ?? [];
        $out = ['unread' => (int) $this->db->value(
            "SELECT COUNT(*) FROM messages m JOIN message_threads t ON t.id = m.thread_id WHERE t.child_id = ? AND t.guardian_id = ? AND m.sender = 'STAFF' AND m.read_at IS NULL",
            [$link['child_id'], $link['guardian']['id']]
        ), 'next_appointment' => null, 'followups_unread' => 0, 'followups_total' => 0, 'recent' => [],
            'since' => $this->db->value("SELECT MIN(decided_at) FROM child_status_history WHERE child_id = ? AND to_status = 'INSCRIT'", [$link['child_id']])];
        // Mêmes filtres que les pages dédiées : aucun accès supplémentaire, seulement un aperçu.
        if (!empty($perms['portal.appointments.view'])) {
            $out['next_appointment'] = $this->db->one(
                "SELECT uuid, kind, starts_at, status FROM appointments
                 WHERE child_id = ? AND kind IN ('REUNION_PARENTS','BILAN') AND status IN ('DEMANDE','CONFIRME') AND starts_at >= ? ORDER BY starts_at ASC LIMIT 1",
                [$link['child_id'], gmdate('Y-m-d H:i:s')]
            );
        }
        if (!empty($perms['portal.followups.view'])) {
            $out['recent'] = $this->db->all(
                "SELECT r.uuid, r.kind, r.occurred_at,
                        (SELECT COUNT(*) FROM record_reads d WHERE d.record_id = r.id AND d.guardian_id = ?) AS is_read
                 FROM clinical_records r
                 WHERE r.child_id = ? AND r.visibility = 'PARENT' AND r.status = 'VALIDE' AND r.kind <> 'MEDICAL' AND r.deleted_at IS NULL
                 ORDER BY r.occurred_at DESC LIMIT 3",
                [$link['guardian']['id'], $link['child_id']]
            );
            $out['followups_total'] = (int) $this->db->value(
                "SELECT COUNT(*) FROM clinical_records r WHERE r.child_id = ? AND r.visibility = 'PARENT' AND r.status = 'VALIDE' AND r.kind <> 'MEDICAL' AND r.deleted_at IS NULL",
                [$link['child_id']]
            );
            $out['followups_unread'] = (int) $this->db->value(
                "SELECT COUNT(*) FROM clinical_records r
                 WHERE r.child_id = ? AND r.visibility = 'PARENT' AND r.status = 'VALIDE' AND r.kind <> 'MEDICAL' AND r.deleted_at IS NULL
                   AND NOT EXISTS (SELECT 1 FROM record_reads d WHERE d.record_id = r.id AND d.guardian_id = ?)",
                [$link['child_id'], $link['guardian']['id']]
            );
        }
        return $out;
    }

    // ---- téléchargements : lien signé à courte durée, lié à l'utilisateur et au document ----

    public function signedDocumentPath(int $userId, string $docUuid): string
    {
        $exp = time() + self::DOC_TTL;
        return '/portal/dl/' . $docUuid . '?e=' . $exp . '&s=' . $this->crypto->mac("doc|$userId|$docUuid|$exp", 'portal');
    }

    public function verifySignature(int $userId, string $docUuid, int $exp, string $sig): bool
    {
        return $exp >= time() && hash_equals($this->crypto->mac("doc|$userId|$docUuid|$exp", 'portal'), $sig);
    }

    /**
     * Document partagé d'un enfant du parent (droit déjà exigé). 404 si non partagé / d'un autre enfant.
     * @param array<string,mixed> $link @return array<string,mixed>
     */
    public function sharedDocument(array $link, string $docUuid): array
    {
        return $this->db->one(
            "SELECT * FROM documents WHERE uuid = ? AND owner_type = 'child' AND owner_id = ? AND visibility = 'GUARDIAN_SHARED' AND deleted_at IS NULL",
            [$docUuid, $link['child_id']]
        ) ?? throw HttpException::notFound();
    }

    /** @return array{meta:array<string,mixed>,bytes:string} */
    public function readDocument(array $link, array $doc, int $userId, Request $request): array
    {
        return $this->documents->readRow($doc, (int) $link['child_id'], $userId, $request);
    }

    /** Retrouve le lien (donc l'enfant) d'un document partagé pour l'utilisateur : le droit est revérifié à la livraison. @return array<string,mixed> */
    public function linkForDocument(PortalAccess $access, int $userId, string $docUuid): array
    {
        $row = $this->db->one("SELECT d.owner_id, c.uuid FROM documents d JOIN children c ON c.id = d.owner_id WHERE d.uuid = ? AND d.owner_type = 'child' AND d.deleted_at IS NULL", [$docUuid]);
        if ($row === null) {
            throw HttpException::notFound();
        }
        return $access->link($userId, (string) $row['uuid'], 'portal.documents.view');
    }

    private function log(int $userId, int $childId, string $resource, Request $request): void
    {
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $childId, 'resource' => $resource, 'purpose' => null, 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
    }

    /** @return array<string,mixed> */
    private function openJson(string $enc, string $purpose): array
    {
        $t = $this->decryptText($enc, $purpose);
        $d = $t === null ? null : json_decode($t, true);
        return is_array($d) ? $d : [];
    }

    private function decryptText(string $enc, string $purpose): ?string
    {
        try {
            return $this->crypto->decrypt($enc, $purpose);
        } catch (\Throwable) {
            return null;
        }
    }
}
