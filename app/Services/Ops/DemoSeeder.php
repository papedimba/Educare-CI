<?php

declare(strict_types=1);

namespace App\Services\Ops;

use App\Core\Database;
use App\Core\Request;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\BillingService;
use App\Services\CareTeamService;
use App\Services\ChildService;
use App\Services\GuardianService;
use App\Services\PaymentService;
use App\Services\ReferenceService;
use App\Services\TherapyService;
use App\Services\UserService;
use App\Services\Auth\PasswordHasher;
use App\Core\Uuid;

/**
 * Jeu de données D'EXEMPLE, entièrement fictif (noms inventés, adresses e-mail en « example.test », téléphones factices),
 * pour essayer l'application. Tout passe par les services métier : mêmes règles, mêmes journaux d'audit, mêmes écritures comptables.
 * Refuse de s'exécuter si des enfants existent déjà (jamais de mélange avec de vraies données).
 */
final class DemoSeeder
{
    private const STAFF = [
        ['educ', 'Awa Traoré', 'educateur_specialise'], ['ortho', 'Mariam Diallo', 'orthophoniste'], ['psychomot', 'Kofi Mensah', 'psychomotricien'],
        ['ens1', 'Yao Kouassi', 'enseignant'], ['ens2', 'Estelle Aka', 'enseignant'], ['rp', 'Aïcha Koné', 'responsable_pedagogique'],
        ['compta', 'Fatou Bamba', 'comptable'], ['secretariat', 'Serge N\'Guessan', 'secretaire'], ['assist', 'Salimata Ouattara', 'assistant_direction'],
    ];

    /** [prénom, nom, naissance, sexe, statut visé] */
    private const CHILDREN = [
        ['Kevin', 'Aboa', '2016-04-12', 'M', 'INSCRIT'], ['Mélissa', 'Brou', '2017-09-03', 'F', 'INSCRIT'], ['Ismaël', 'Cissé', '2015-01-25', 'M', 'INSCRIT'],
        ['Rachel', 'Dago', '2018-06-18', 'F', 'INSCRIT'], ['Yannick', 'Essoh', '2016-11-30', 'M', 'INSCRIT'], ['Nadège', 'Fofana', '2019-02-08', 'F', 'INSCRIT'],
        ['Samuel', 'Gnahoré', '2017-05-21', 'M', 'INSCRIT'], ['Inès', 'Hien', '2018-12-02', 'F', 'INSCRIT'], ['Axel', 'Irié', '2020-03-14', 'M', 'INSCRIT'],
        ['Linda', 'Jean-Baptiste', '2019-08-27', 'F', 'EN_EVALUATION'], ['Marc', 'Kacou', '2021-01-09', 'M', 'PREINSCRIT'], ['Esther', 'Lago', '2020-10-05', 'F', 'LISTE_ATTENTE'],
    ];

    public function __construct(private readonly Database $db, private readonly \App\Core\Container $c)
    {
    }

    /** @return array{accounts:list<array{0:string,1:string,2:string}>,children:int,sessions:int,invoices:int,payments:int} */
    public function run(string $superadminEmail): array
    {
        $u = $this->db->one("SELECT id FROM users WHERE email = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [mb_strtolower($superadminEmail)]);
        if ($u === null) {
            throw new \RuntimeException('Compte introuvable ou inactif : ' . $superadminEmail);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM children') > 0) {
            throw new \RuntimeException('Des enfants existent déjà : les données d\'exemple ne se chargent que dans une application vide.');
        }
        $ac = new AccessControl($this->db);
        $actor = new Actor((int) $u['id'], $ac->permissionsFor((int) $u['id']), $ac->scopeFor((int) $u['id']));
        $req = new Request('POST', '/', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $antenne = (string) $this->db->value("SELECT uuid FROM antennes WHERE is_active = 1 ORDER BY id LIMIT 1");

        // personnel
        $users = $this->c->get(UserService::class);
        $accounts = [];
        $uuid = [];
        foreach (self::STAFF as [$key, $name, $role]) {
            $email = $key . '.demo@example.test';
            $r = $users->create($actor, ['email' => $email, 'display_name' => $name . ' (exemple)', 'roles' => [(string) $this->db->value('SELECT uuid FROM roles WHERE code = ?', [$role])], 'antennes' => [$antenne]], $req);
            $uuid[$key] = $r['uuid'];
            $accounts[] = [$email, $r['temporary_password'], $role];
        }

        // année, classes, salles
        $ref = $this->c->get(ReferenceService::class);
        $year = (string) $this->db->value('SELECT uuid FROM school_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
        if ($year === '') {
            $y = (int) gmdate('n') >= 9 ? (int) gmdate('Y') : (int) gmdate('Y') - 1;
            $year = $ref->create($actor, 'school-years', ['label' => $y . '-' . ($y + 1), 'start_date' => $y . '-09-01', 'end_date' => ($y + 1) . '-07-31', 'is_current' => '1'], $req);
        }
        $antenneId = (string) $this->db->value('SELECT id FROM antennes WHERE uuid = ?', [$antenne]);
        $yearId = (string) $this->db->value('SELECT id FROM school_years WHERE uuid = ?', [$year]);
        $groups = [];
        foreach ([['Classe Soleil', 'CLASSE'], ['Groupe Papillons', 'GROUPE']] as [$n, $k]) {
            $groups[] = $ref->create($actor, 'groups', ['antenne_id' => $antenneId, 'school_year_id' => $yearId, 'name' => $n, 'kind' => $k, 'capacity' => '12', 'is_active' => '1'], $req);
        }
        $rooms = [];
        foreach (['Salle Arc-en-ciel', 'Salle Calme', 'Salle de motricité'] as $n) {
            $rooms[] = $ref->create($actor, 'rooms', ['antenne_id' => $antenneId, 'name' => $n, 'capacity' => '8', 'is_active' => '1'], $req);
        }

        // enfants, responsables, inscriptions, équipes de suivi
        $children = $this->c->get(ChildService::class);
        $guardians = $this->c->get(GuardianService::class);
        $team = $this->c->get(CareTeamService::class);
        $kids = [];
        $i = 0;
        foreach (self::CHILDREN as [$first, $last, $birth, $sex, $target]) {
            $i++;
            $cu = $children->create($actor, ['antenne' => $antenne, 'last_name' => $last, 'first_name' => $first, 'birth_date' => $birth, 'sex' => $sex, 'nationality' => 'Ivoirienne', 'languages' => 'Français', 'address' => 'Abidjan (adresse fictive)'], $req);
            $guardians->addNew($actor, $cu, ['last_name' => $last, 'first_name' => $sex === 'M' ? 'Joseph' : 'Hélène', 'phone' => sprintf('+225 00 00 00 %02d %02d', $i, $i), 'relationship' => $sex === 'M' ? 'PERE' : 'MERE',
                'has_parental_authority' => '1', 'is_primary' => '1', 'is_financial_responsible' => '1'], $req);
            if ($i % 3 === 0) {
                $guardians->addNew($actor, $cu, ['last_name' => $last, 'first_name' => 'Christiane', 'phone' => sprintf('+225 00 00 01 %02d %02d', $i, $i), 'relationship' => 'MERE', 'has_parental_authority' => '1'], $req);
            }
            if (in_array($target, ['EN_EVALUATION', 'ADMIS', 'INSCRIT'], true)) {
                $children->changeStatus($actor, $cu, 'EN_EVALUATION', 'Évaluation d\'entrée (données d\'exemple)', $req);
            }
            if ($target === 'LISTE_ATTENTE') {
                $children->changeStatus($actor, $cu, 'LISTE_ATTENTE', 'Aucune place disponible pour le moment (exemple)', $req);
            }
            if ($target === 'INSCRIT') {
                $children->changeStatus($actor, $cu, 'ADMIS', 'Admission prononcée (exemple)', $req);
                $children->enroll($actor, $cu, $year, $groups[$i % 2], $req);
                $team->add($actor, $cu, $uuid['educ'], 'REFERENT', $req);
                $team->add($actor, $cu, $uuid['ortho'], 'ORTHOPHONISTE', $req);
                if ($i % 2 === 1) {
                    $team->add($actor, $cu, $uuid['psychomot'], 'PSYCHOMOTRICIEN', $req);
                }
                $kids[] = ['uuid' => $cu, 'last' => $last, 'first' => $first, 'psy' => $i % 2 === 1];
            }
        }

        // séances des deux prochaines semaines (jours ouvrés)
        $therapy = $this->c->get(TherapyService::class);
        $nSessions = 0;
        $day = new \DateTimeImmutable('next monday', new \DateTimeZone('Africa/Abidjan'));
        for ($d = 0; $d < 10; $d++) {
            $date = $day->modify('+' . (intdiv($d, 5) * 7 + $d % 5) . ' days')->format('Y-m-d');
            $slot = 0;
            foreach ($kids as $k => $kid) {
                if (($k + $d) % 5 !== 0) {
                    continue; // un enfant sur cinq chaque jour : agenda réaliste, sans conflits
                }
                $h = 8 + $slot * 2;
                $slot++;
                $therapy->schedule($actor, ['antenne' => $antenne, 'therapist' => $uuid['ortho'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'room' => $rooms[0],
                    'starts_at' => sprintf('%s %02d:00', $date, $h), 'ends_at' => sprintf('%s %02d:45', $date, $h), 'children' => [$kid['uuid']]], $req);
                $nSessions++;
            }
        }
        $psyKids = array_values(array_map(static fn (array $k): string => $k['uuid'], array_filter($kids, static fn (array $k): bool => $k['psy'])));
        $therapy->schedule($actor, ['antenne' => $antenne, 'therapist' => $uuid['psychomot'], 'specialty' => 'PSYCHOMOTRICITE', 'kind' => 'COLLECTIVE', 'room' => $rooms[2],
            'starts_at' => $day->modify('+2 days')->format('Y-m-d') . ' 14:00', 'ends_at' => $day->modify('+2 days')->format('Y-m-d') . ' 15:00', 'children' => array_slice($psyKids, 0, 6)], $req);
        $nSessions++;

        // facturation : scolarité, factures émises, encaissements en espèces
        $acct = $this->c->get(\App\Services\AccountingService::class);
        $today = gmdate('Y-m-d');
        if ((int) $this->db->value('SELECT COUNT(*) FROM accounting_periods WHERE start_date <= ? AND end_date >= ?', [$today, $today]) === 0) {
            $acct->openFiscalYear($actor, (int) gmdate('Y'), $req);
        }
        $billing = $this->c->get(BillingService::class);
        $pay = $this->c->get(PaymentService::class);
        $svc = $billing->createService($actor, ['code' => 'SCOL_DEMO', 'label' => 'Scolarité trimestrielle (exemple)', 'category' => 'SCOLARITE'], $req);
        $billing->setTariff($actor, $svc, $year, $antenne, '90000', $req);
        $cash = $pay->createAccount($actor, ['antenne' => $antenne, 'type' => 'CAISSE', 'name' => 'Caisse principale (exemple)'], $req);
        $nInv = 0;
        $nPay = 0;
        foreach (array_slice($kids, 0, 6) as $k => $kid) {
            $payer = $billing->createPayer($actor, ['antenne' => $antenne, 'type' => 'FAMILLE', 'name' => 'Famille ' . mb_strtoupper($kid['last']) . ' (exemple)'], $req);
            $inv = $billing->createDraft($actor, ['antenne' => $antenne, 'payer' => $payer, 'school_year' => $year, 'due_date' => gmdate('Y-m-d', strtotime('+30 days'))], $req);
            $billing->addLine($actor, $inv, ['service' => $svc, 'child' => $kid['uuid'], 'qty' => 1], $req);
            $billing->issue($actor, $inv, $req);
            $nInv++;
            if ($k < 4) { // 0, 1 : payées en totalité ; 2, 3 : acompte
                $amount = $k < 2 ? '90000' : '40000';
                $p = $pay->record($actor, ['payer' => $payer, 'account' => $cash, 'method' => 'ESPECES', 'amount' => $amount], $req);
                $pay->allocate($actor, $p, $inv, $amount, $req);
                $nPay++;
            }
        }
        foreach ($this->parents((int) $u['id'], $req) as $p) {
            $accounts[] = $p;
        }
        return ['accounts' => $accounts, 'children' => count(self::CHILDREN), 'sessions' => $nSessions, 'invoices' => $nInv, 'payments' => $nPay];
    }

    /**
     * Crée trois comptes d'Espace Parents FICTIFS (responsable principal d'enfants d'exemple inscrits).
     * Ne touche que les responsables au numéro factice « +225 00 00 00 » sans compte. Mot de passe temporaire à changer.
     *
     * @return list<array{0:string,1:string,2:string}>
     */
    public function parents(int $actorId, ?Request $req = null): array
    {
        $role = $this->db->one("SELECT id FROM roles WHERE code = 'parent'");
        if ($role === null) {
            throw new \RuntimeException('Rôle parent absent : lancer seed:base.');
        }
        $rows = $this->db->all(
            "SELECT g.id, g.first_name, g.last_name FROM guardians g
             JOIN child_guardians cg ON cg.guardian_id = g.id AND cg.is_primary = 1 AND cg.valid_to IS NULL
             JOIN children c ON c.id = cg.child_id AND c.status = 'INSCRIT'
             WHERE g.user_id IS NULL AND g.phone LIKE '+225 00 00 00%' ORDER BY g.id LIMIT 3"
        );
        $hasher = $this->c->get(PasswordHasher::class);
        $out = [];
        $n = 0;
        foreach ($rows as $g) {
            $n++;
            $email = 'parent' . $n . '.demo@example.test';
            if ($this->db->one('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
                continue;
            }
            $temp = UserService::temporaryPassword();
            $now = gmdate('Y-m-d H:i:s');
            $this->db->transaction(function () use ($g, $email, $temp, $role, $hasher, $actorId, $now): void {
                $uid = $this->db->insert('users', [
                    'uuid' => Uuid::v4(), 'email' => $email, 'display_name' => trim($g['first_name'] . ' ' . $g['last_name']) . ' (exemple)',
                    'password_hash' => $hasher->hash($temp), 'user_type' => 'GUARDIAN', 'status' => 'ACTIVE', 'must_change_password' => 1,
                    'created_by' => $actorId, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->db->insert('user_roles', ['user_id' => $uid, 'role_id' => $role['id'], 'valid_from' => $now]);
                $this->db->update('guardians', ['user_id' => $uid, 'email' => $email, 'updated_at' => $now], ['id' => $g['id']]);
            });
            $out[] = [$email, $temp, 'parent (Espace Parents)'];
        }
        return $out;
    }
}
