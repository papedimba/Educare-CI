<?php
declare(strict_types=1);

namespace App\Services\Site;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\Portal\NotificationService;

/**
 * Demandes publiques (contact, préinscription, rendez-vous) : antispam (champ piège, délai minimal, limite par IP, doublons),
 * contenu chiffré, file de modération manuelle. Aucune écriture dans les dossiers enfants : le personnel recontacte la famille.
 */
final class PublicRequestService
{
    public const KINDS = ['CONTACT' => 'Contact', 'PREINSCRIPTION' => 'Préinscription', 'RDV' => 'Demande de rendez-vous'];
    public const NEEDS = ['EVALUATION' => 'Évaluation / orientation', 'ACCOMPAGNEMENT' => 'Accompagnement thérapeutique', 'SCOLARISATION' => 'Scolarisation adaptée', 'INTERNAT' => 'Internat', 'AUTRE' => 'Autre besoin'];
    public const PURPOSES = ['PREMIER_CONTACT' => 'Premier contact', 'VISITE' => 'Visite de l\'établissement', 'AUTRE' => 'Autre'];
    public const PERIODS = ['MATIN' => 'Matin', 'APRES_MIDI' => 'Après-midi', 'INDIFFERENT' => 'Indifférent'];
    public const STATUSES = ['NOUVELLE' => 'Nouvelle', 'EN_COURS' => 'En cours', 'TRAITEE' => 'Traitée', 'REJETEE' => 'Rejetée'];
    private const PURPOSE = 'site';
    public const MIN_FILL_SECONDS = 4;
    public const MAX_FILL_SECONDS = 7200;
    public const MAX_PER_HOUR = 5;
    public const MAX_PER_DAY = 15;

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {
    }

    // ---------- anti-abus ----------

    public static function ipHash(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) Env::get('APP_KEY', 'educare'));
    }

    /** Jeton signé portant l'heure d'affichage du formulaire. */
    public function formToken(?int $now = null): string
    {
        $t = (string) ($now ?? time());
        return $t . '.' . hash_hmac('sha256', 'site-form|' . $t, (string) Env::get('APP_KEY', 'educare'));
    }

    /** @return 'ok'|'fast'|'expired'|'forged' */
    public function checkToken(string $token, ?int $now = null): string
    {
        $now ??= time();
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0]) || !hash_equals(hash_hmac('sha256', 'site-form|' . $parts[0], (string) Env::get('APP_KEY', 'educare')), $parts[1])) {
            return 'forged';
        }
        $age = $now - (int) $parts[0];
        return $age < self::MIN_FILL_SECONDS ? 'fast' : ($age > self::MAX_FILL_SECONDS ? 'expired' : 'ok');
    }

    private function attempt(string $ipHash, string $outcome): void
    {
        $this->db->insert('site_form_attempts', ['ip_hash' => $ipHash, 'outcome' => $outcome, 'created_at' => gmdate('Y-m-d H:i:s')]);
    }

    private function limited(string $ipHash): bool
    {
        $h = (int) $this->db->value("SELECT COUNT(*) FROM site_form_attempts WHERE ip_hash = ? AND created_at >= ?", [$ipHash, gmdate('Y-m-d H:i:s', time() - 3600)]);
        $d = (int) $this->db->value("SELECT COUNT(*) FROM site_form_attempts WHERE ip_hash = ? AND created_at >= ?", [$ipHash, gmdate('Y-m-d H:i:s', time() - 86400)]);
        return $h >= self::MAX_PER_HOUR || $d >= self::MAX_PER_DAY;
    }

    // ---------- dépôt ----------

    /**
     * @param array<string,mixed> $in
     * @return string 'ACCEPTE' (stockée), 'IGNORE' (robot ou doublon : réponse identique, rien de stocké) ; un envoi trop rapide lève une ValidationException
     * @throws ValidationException erreurs de saisie ou limite atteinte
     */
    public function submit(string $kind, array $in, Request $request): string
    {
        if (!isset(self::KINDS[$kind])) {
            throw HttpException::notFound();
        }
        $ip = self::ipHash($request->ip());
        if ($this->limited($ip)) {
            $this->attempt($ip, 'LIMITE');
            throw new ValidationException(['limit' => 'Trop de demandes depuis votre connexion. Réessayez plus tard ou appelez-nous.']);
        }
        if (trim((string) ($in['website'] ?? '')) !== '') { // champ piège rempli
            $this->attempt($ip, 'BOT');
            return 'IGNORE';
        }
        $tok = $this->checkToken((string) ($in['_t'] ?? ''));
        if ($tok === 'forged') {
            $this->attempt($ip, 'BOT');
            return 'IGNORE';
        }
        if ($tok === 'fast') { // une personne pressée (remplissage automatique) ne doit pas perdre son message en silence
            $this->attempt($ip, 'BOT'); // compte quand même dans la limite par adresse
            throw new ValidationException(['form' => 'Merci de patienter quelques secondes, puis appuyez de nouveau sur « Envoyer » : votre saisie est conservée.']);
        }
        if ($tok === 'expired') {
            $this->attempt($ip, 'INVALIDE');
            throw new ValidationException(['form' => 'Le formulaire a expiré : vérifiez vos informations et renvoyez-le.']);
        }
        try {
            [$antenneId, $payload] = $this->validate($kind, $in);
        } catch (ValidationException $e) {
            $this->attempt($ip, 'INVALIDE');
            throw $e;
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $sig = hash('sha256', $kind . '|' . $json);
        foreach ($this->db->all('SELECT payload_enc FROM public_requests WHERE ip_hash = ? AND created_at >= ? AND kind = ? ORDER BY id DESC LIMIT 10', [$ip, gmdate('Y-m-d H:i:s', time() - 86400), $kind]) as $r) {
            if (hash('sha256', $kind . '|' . $this->crypto->decrypt((string) $r['payload_enc'], self::PURPOSE)) === $sig) {
                $this->attempt($ip, 'DOUBLON');
                return 'IGNORE';
            }
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('public_requests', ['uuid' => $uuid, 'kind' => $kind, 'antenne_id' => $antenneId, 'payload_enc' => $this->crypto->encrypt($json, self::PURPOSE), 'status' => 'NOUVELLE', 'consent_at' => $now, 'ip_hash' => $ip, 'created_at' => $now]);
        $this->attempt($ip, 'ACCEPTE');
        $this->notifications->notifyPermissionHolders('site.requests', $antenneId, 'Site public', 'Une nouvelle demande a été reçue du site public.', '/site-admin/requests/' . $uuid);
        return 'ACCEPTE';
    }

    /** @param array<string,mixed> $in @return array{0:int,1:array<string,mixed>} */
    private function validate(string $kind, array $in): array
    {
        $s = static fn (string $k, int $max = 500): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max + 1);
        $name = $s('name', 100);
        $phone = $s('phone', 30);
        $email = $s('email', 150);
        $msg = str_replace("\r\n", "\n", $s('message', 1500));
        $e = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $e['name'] = 'Nom de 2 à 100 caractères.';
        }
        if ($phone !== '' && !preg_match('/^\+?[0-9 .\-()]{6,30}$/', $phone)) {
            $e['phone'] = 'Numéro de téléphone invalide.';
        }
        if ($email !== '' && (mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $e['email'] = 'Adresse e-mail invalide.';
        }
        if ($phone === '' && $email === '') {
            $e['contact'] = 'Indiquez un téléphone ou une adresse e-mail pour être recontacté.';
        }
        if (mb_strlen($msg) > ($kind === 'CONTACT' ? 1500 : 1000) || ($kind === 'CONTACT' && mb_strlen($msg) < 10)) {
            $e['message'] = $kind === 'CONTACT' ? 'Message de 10 à 1500 caractères.' : 'Message : 1000 caractères maximum.';
        }
        if (($in['consent'] ?? '') !== '1') {
            $e['consent'] = 'Votre accord est nécessaire pour que nous puissions vous recontacter.';
        }
        $antenneId = 0;
        $listed = $this->db->all('SELECT id, uuid FROM antennes WHERE is_active = 1 AND public_listed = 1');
        $asked = $s('antenne', 36);
        foreach ($listed as $a) {
            if ($a['uuid'] === $asked) {
                $antenneId = (int) $a['id'];
            }
        }
        if ($antenneId === 0) {
            if ($kind !== 'CONTACT' && $asked !== '') {
                $e['antenne'] = 'Antenne invalide.';
            }
            $hq = $this->db->value('SELECT id FROM antennes WHERE is_active = 1 ORDER BY is_headquarters DESC, id LIMIT 1');
            $antenneId = (int) $hq;
        }
        $payload = ['name' => $name, 'phone' => $phone, 'email' => $email, 'message' => $msg];
        if ($kind === 'PREINSCRIPTION') {
            $cf = $s('child_first_name', 60);
            $by = filter_var($in['child_birth_year'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => (int) gmdate('Y') - 25, 'max_range' => (int) gmdate('Y')]]);
            $need = $s('need', 20);
            if (mb_strlen($cf) < 2 || mb_strlen($cf) > 60) {
                $e['child_first_name'] = 'Prénom de l\'enfant : 2 à 60 caractères.';
            }
            if ($by === false) {
                $e['child_birth_year'] = 'Année de naissance invalide.';
            }
            if (!isset(self::NEEDS[$need])) {
                $e['need'] = 'Choisissez le besoin principal.';
            }
            $payload += ['child_first_name' => $cf, 'child_birth_year' => $by === false ? null : $by, 'need' => $need];
        } elseif ($kind === 'RDV') {
            $purpose = $s('purpose', 20);
            $period = $s('period', 12);
            $date = $s('wished_date', 10);
            if (!isset(self::PURPOSES[$purpose])) {
                $e['purpose'] = 'Choisissez l\'objet du rendez-vous.';
            }
            if (!isset(self::PERIODS[$period])) {
                $e['period'] = 'Choisissez un moment de la journée.';
            }
            if ($date !== '') {
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if ($d === false || $d->format('Y-m-d') !== $date || $date <= gmdate('Y-m-d') || $date > gmdate('Y-m-d', strtotime('+90 days'))) {
                    $e['wished_date'] = 'Date souhaitée : dans les 90 prochains jours.';
                }
            }
            $payload += ['purpose' => $purpose, 'period' => $period, 'wished_date' => $date];
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        return [$antenneId, $payload];
    }

    // ---------- traitement par le personnel ----------

    /** @return list<array<string,mixed>> */
    public function requests(Actor $actor, string $status = ''): array
    {
        if (!$actor->can('site.requests')) {
            throw HttpException::forbidden();
        }
        [$cond, $p] = $actor->scope->sql('r.antenne_id');
        $sql = "SELECT r.uuid, r.kind, r.status, r.created_at, a.name AS antenne_name FROM public_requests r JOIN antennes a ON a.id = r.antenne_id WHERE $cond";
        if (isset(self::STATUSES[$status])) {
            $sql .= ' AND r.status = ?';
            $p[] = $status;
        }
        return $this->db->all($sql . ' ORDER BY r.status = \'NOUVELLE\' DESC, r.created_at DESC LIMIT 300', $p);
    }

    /** Demande déchiffrée ; la consultation est journalisée. @return array<string,mixed> */
    public function request(Actor $actor, string $uuid, Request $request): array
    {
        if (!$actor->can('site.requests')) {
            throw HttpException::forbidden();
        }
        $r = $this->db->one('SELECT r.*, a.name AS antenne_name, u.display_name AS handler FROM public_requests r JOIN antennes a ON a.id = r.antenne_id LEFT JOIN users u ON u.id = r.handled_by WHERE r.uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        $r['data'] = json_decode($this->crypto->decrypt((string) $r['payload_enc'], self::PURPOSE), true, 8, JSON_THROW_ON_ERROR);
        unset($r['payload_enc'], $r['ip_hash']);
        $this->audit->log('site.request_viewed', $actor->id, 'public_request', $uuid, null, null, (int) $r['antenne_id'], $request);
        return $r;
    }

    public function handle(Actor $actor, string $uuid, string $status, Request $request): void
    {
        if (!$actor->can('site.requests')) {
            throw HttpException::forbidden();
        }
        $r = $this->db->one('SELECT id, antenne_id, status FROM public_requests WHERE uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        $allowed = ['NOUVELLE' => ['EN_COURS', 'TRAITEE', 'REJETEE'], 'EN_COURS' => ['TRAITEE', 'REJETEE']];
        if (!in_array($status, $allowed[$r['status']] ?? [], true)) {
            throw new ValidationException(['status' => 'Changement de statut impossible.']);
        }
        $this->db->update('public_requests', ['status' => $status, 'handled_by' => $actor->id, 'handled_at' => gmdate('Y-m-d H:i:s')], ['id' => $r['id']]);
        $this->audit->log('site.request_' . strtolower($status), $actor->id, 'public_request', $uuid, ['status' => $r['status']], ['status' => $status], (int) $r['antenne_id'], $request);
    }

    /** Suppression définitive des demandes plus anciennes que la durée de conservation (données personnelles). @return int nombre de demandes supprimées */
    public function purge(int $months, ?int $userId = null): int
    {
        $cut = gmdate('Y-m-d H:i:s', strtotime("-{$months} months"));
        $n = $this->db->execute('DELETE FROM public_requests WHERE created_at < ?', [$cut]);
        $this->db->execute('DELETE FROM site_form_attempts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', strtotime('-30 days'))]);
        $this->audit->log('site.requests_purged', $userId, 'site', 'requests', null, ['count' => $n, 'months' => $months], null, null);
        return $n;
    }
}
