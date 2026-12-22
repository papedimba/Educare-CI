<?php

declare(strict_types=1);

namespace App\Services\Ops;

use App\Core\Container;
use App\Core\Database;
use App\Core\Request;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AppointmentService;
use App\Services\AssessmentTemplateService;
use App\Services\AttendanceService;
use App\Services\ClinicalAccess;
use App\Services\ClinicalService;
use App\Services\LeaveService;
use App\Services\PpaService;
use App\Services\SchoolService;
use App\Services\TimetableService;
use App\Services\UserService;
use App\Services\Portal\PortalAccess;
use App\Services\Portal\MessagingService;
use App\Services\Portal\PortalRequestService;
use App\Services\Boarding\BoardingService;
use App\Services\Boarding\BoardingReportService;
use App\Services\Boarding\BoardingStaffService;
use App\Services\Boarding\BoardingActivityService;
use App\Services\Boarding\BoardingBillingService;
use App\Services\SubscriptionService;
use App\Services\PayrollService;
use App\Services\ExpenseService;
use App\Services\PaymentService;
use App\Services\Intervention\InterventionService;
use App\Services\Intervention\InterventionReportService;
use App\Services\Aesh\AeshService;
use App\Services\Aesh\AeshTeachingService;
use App\Services\Aesh\AeshAssessmentService;
use App\Services\BillingService;
use App\Services\Leisure\LeisureService;
use App\Services\Support\SupportService;
use App\Services\Coaching\CoachingService;
use App\Services\Coaching\CoachingWorkshopService;

/**
 * Données d'EXEMPLE (suite de DemoSeeder) : tous les modules, entièrement fictifs. Tout passe par les services métier.
 * S'exécute une seule fois, sur une application chargée par DemoSeeder (marqueur dans `settings`).
 */
final class DemoSeederModules
{
    private const MARK = 'demo.modules_loaded';

    private Request $req;
    private string $antenne = '';
    /** @var array<string,Actor> */
    private array $actors = [];

    public function __construct(private readonly Database $db, private readonly Container $c)
    {
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '127.0.0.1']);
    }

    /** @var list<array{0:string,1:string,2:string}> comptes créés par ce module */
    public array $accounts = [];

    /** @return array<string,int> compteurs par module */
    public function run(string $superadminEmail): array
    {
        if ((int) $this->db->value('SELECT COUNT(*) FROM settings WHERE setting_key = ?', [self::MARK]) > 0) {
            throw new \RuntimeException('Les modules d\'exemple sont déjà chargés.');
        }
        if ((int) $this->db->value("SELECT COUNT(*) FROM users WHERE email = 'educ.demo@example.test'") === 0) {
            throw new \RuntimeException('Chargez d\'abord les données de base (demo:seed).');
        }
        $this->antenne = (string) $this->db->value('SELECT a.uuid FROM antennes a JOIN children c ON c.current_antenne_id = a.id ORDER BY c.id LIMIT 1');
        $this->actors['root'] = $this->actorByEmail($superadminEmail);
        $n = [];
        $this->extraStaff();
        $n += $this->school();
        $n += $this->care();
        $n += $this->activities();
        $n += $this->schools();
        $n += $this->aesh();
        $n += $this->boarding();
        $n += $this->finance();
        $n += $this->portal();
        $this->db->insert('settings', ['antenne_id' => null, 'setting_key' => self::MARK, 'setting_value' => '1', 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $n;
    }

    // ------------------------------------------------------------------ outils

    private const EXTRA_STAFF = [
        ['surveillant', 'Moussa Sanogo', 'surveillant_internat'], ['infirmier', 'Prisca Yapi', 'infirmier'], ['formateur', 'Grégoire Tano', 'formateur_aesh'],
        ['transport', 'Lassina Coulibaly', 'responsable_transport'], ['restauration', 'Rosine Kra', 'responsable_restauration'], ['directeur', 'Adjoua Konan', 'directeur_antenne'],
    ];

    private function extraStaff(): void
    {
        $users = $this->c->get(UserService::class);
        foreach (self::EXTRA_STAFF as [$key, $name, $role]) {
            $email = $key . '.demo@example.test';
            if ((int) $this->db->value('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) > 0) {
                continue;
            }
            $r = $users->create($this->as('root'), ['email' => $email, 'display_name' => $name . ' (exemple)', 'roles' => [(string) $this->db->value('SELECT uuid FROM roles WHERE code = ?', [$role])], 'antennes' => [$this->antenne]], $this->req);
            $this->accounts[] = [$email, $r['temporary_password'], $role];
        }
    }

    private function actorByEmail(string $email): Actor
    {
        $id = (int) $this->db->value('SELECT id FROM users WHERE email = ?', [mb_strtolower($email)]);
        if ($id === 0) {
            throw new \RuntimeException('Compte introuvable : ' . $email);
        }
        $ac = new AccessControl($this->db);
        return new Actor($id, $ac->permissionsFor($id), $ac->scopeFor($id));
    }

    private function as(string $key): Actor
    {
        return $this->actors[$key] ??= $this->actorByEmail($key . '.demo@example.test');
    }

    private function uuidOf(string $key): string
    {
        return (string) $this->db->value('SELECT uuid FROM users WHERE email = ?', [$key . '.demo@example.test']);
    }

    /** @return list<array<string,mixed>> enfants inscrits (lignes complètes) */
    private function enrolled(): array
    {
        return $this->db->all("SELECT * FROM children WHERE status = 'INSCRIT' ORDER BY id");
    }

    /** @return list<array<string,mixed>> */
    private function groups(): array
    {
        return $this->db->all('SELECT * FROM classes_groups WHERE is_active = 1 ORDER BY id');
    }

    // ------------------------------------------------------------------ scolarité

    /** @return array<string,int> */
    private function school(): array
    {
        $root = $this->as('root');
        $tt = $this->c->get(TimetableService::class);
        $sc = $this->c->get(SchoolService::class);
        $att = $this->c->get(AttendanceService::class);
        $rooms = $this->db->all('SELECT uuid FROM rooms WHERE is_active = 1 ORDER BY id');
        $groups = $this->groups();
        $subjects = ['Mathématiques', 'Français', 'Éveil et motricité', 'Arts plastiques'];
        $slots = 0;
        $grades = 0;
        $reports = 0;
        $calls = 0;

        foreach ($groups as $gi => $g) {
            $teacher = $gi === 0 ? 'ens1' : 'ens2';
            $tt->assign($root, $g['uuid'], $this->uuidOf($teacher), $this->req);
            foreach ($subjects as $si => $subject) {
                foreach ([1 + $si % 5, 3 + $si % 3] as $wd) {
                    $start = 8 + $si * 2;
                    $tt->addSlot($root, $g['uuid'], [
                        'weekday' => (string) $wd, 'start_time' => sprintf('%02d:00', $start), 'end_time' => sprintf('%02d:50', $start),
                        'subject' => $subject, 'room' => $rooms[$gi % count($rooms)]['uuid'], 'staff' => $this->uuidOf($teacher),
                    ], $this->req);
                    $slots++;
                }
            }
            // notes du 1er trimestre, mathématiques et français
            $pupils = $this->db->all("SELECT c.uuid FROM enrollments e JOIN children c ON c.id = e.child_id WHERE e.class_group_id = ? AND e.status = 'ACTIVE' AND c.status = 'INSCRIT' ORDER BY c.id", [$g['id']]);
            foreach (['Mathématiques', 'Français'] as $sj => $subject) {
                $scores = [];
                $comments = [];
                foreach ($pupils as $pi => $p) {
                    $scores[$p['uuid']] = (string) (9 + (($pi * 3 + $sj * 2 + $gi) % 10)) . (($pi + $sj) % 2 === 0 ? ',5' : '');
                    $comments[$p['uuid']] = $pi % 3 === 0 ? 'Progrès réguliers (exemple).' : '';
                }
                $grades += $sc->saveGrades($root, $g['uuid'], 'T1', $subject, $scores, $comments, $this->req);
            }
            // bulletins : appréciation, validation, publication pour les deux premiers élèves
            foreach (array_slice($pupils, 0, 3) as $pi => $p) {
                $sc->saveAppreciation($root, $g['uuid'], $p['uuid'], 'T1', 'Élève volontaire, à encourager. Bonne participation en classe (appréciation d\'exemple).', $this->req);
                $sc->validate($root, $g['uuid'], $p['uuid'], 'T1', $this->req);
                if ($pi < 2) {
                    $sc->setPublished($root, $g['uuid'], $p['uuid'], 'T1', true, 'Remise du bulletin aux parents (exemple)', $this->req);
                }
                $reports++;
            }
            // appels des jours ouvrés récents
            $d = new \DateTimeImmutable('today', new \DateTimeZone('Africa/Abidjan'));
            $done = 0;
            for ($back = 0; $back < 7 && $done < 4; $back++) {
                $day = $d->modify("-$back days");
                if ((int) $day->format('N') > 5) {
                    continue;
                }
                $status = [];
                $late = [];
                foreach ($pupils as $pi => $p) {
                    $r = ($pi + $back + $gi) % 7;
                    $status[$p['uuid']] = $r === 0 ? 'ABSENT' : ($r === 1 ? 'RETARD' : ($r === 2 && $back === 1 ? 'EXCUSE' : 'PRESENT'));
                    if ($status[$p['uuid']] === 'RETARD') {
                        $late[$p['uuid']] = 10;
                    }
                }
                $att->save($root, $g['uuid'], $day->format('Y-m-d'), $status, $late, $this->req);
                $done++;
                $calls++;
            }
        }
        return ['créneaux' => $slots, 'notes' => $grades, 'bulletins' => $reports, 'appels' => $calls];
    }

    // ------------------------------------------------------------------ accompagnement

    /** @return array<string,int> */
    private function care(): array
    {
        $acc = $this->c->get(ClinicalAccess::class);
        $clin = $this->c->get(ClinicalService::class);
        $ppa = $this->c->get(PpaService::class);
        $tpl = $this->c->get(AssessmentTemplateService::class);
        $appt = $this->c->get(AppointmentService::class);
        $leave = $this->c->get(LeaveService::class);
        $root = $this->as('root');
        $educ = $this->as('educ');
        $ortho = $this->as('ortho');
        $kids = $this->enrolled();
        $recs = 0;
        $plans = 0;

        $items = AssessmentTemplateService::parseItems("Contact visuel|echelle|0-4\nCompréhension de consignes simples|echelle|0-4\nImitation|echelle|0-4\nObservations libres|texte\nCanal de communication préféré|choix|Gestes,Images,Mots");
        $tplUuid = $tpl->create($educ, ['name' => 'Évaluation de la communication (exemple)', 'specialty' => 'ORTHOPHONIE', 'items' => AssessmentTemplateService::itemsToText($items)], $this->req);
        $template = $tpl->findActive($tplUuid);

        foreach (array_slice($kids, 0, 6) as $i => $kid) {
            $ctxE = $acc->enter($educ, $kid['uuid']);
            $child = $ctxE['child'];
            $clin->validate($educ, $child, $clin->create($educ, $child, 'OBSERVATION', ['title' => 'Observation en groupe', 'text' => 'Participe à l\'activité avec un accompagnement. Regard plus soutenu qu\'au dernier suivi (exemple).', 'visibility' => 'TEAM'], $this->req), $this->req);
            $recs++;
            $clin->create($educ, $child, 'OBSERVATION', ['title' => 'Note personnelle', 'text' => 'Idée d\'activité à tester la semaine prochaine (note privée d\'exemple).', 'visibility' => 'PRIVATE'], $this->req);
            $recs++;
            if ($i < 3) {
                $clin->validate($educ, $child, $clin->create($educ, $child, 'ABC', [
                    'title' => 'Moment de tension à la récréation', 'antecedent' => 'Bruit fort dans la cour.', 'behavior' => 'Se couvre les oreilles et s\'éloigne.',
                    'consequence' => 'Proposition d\'un coin calme, retour progressif au groupe.', 'intensity' => '2', 'duration_seconds' => '240', 'context' => 'Cour de récréation',
                ], $this->req), $this->req);
                $recs++;
            }
            // évaluation structurée (modèle versionné) par l'orthophoniste
            $childO = $acc->enter($ortho, $kid['uuid'])['child'];
            $ans = [];
            foreach ($template['items'] as $it) {
                $ans[$it['id']] = match ($it['type']) {
                    'scale' => (string) min($it['max'], ($i + 1) % ($it['max'] + 1)),
                    'choice' => $it['options'][$i % count($it['options'])],
                    default => 'Évaluation d\'exemple, à compléter lors du prochain bilan.',
                };
            }
            $ev = $clin->create($ortho, $childO, 'EVALUATION', ['title' => 'Évaluation de la communication', 'template' => $tplUuid, 'answers' => $ans, 'text' => ''], $this->req);
            $clin->validate($ortho, $childO, $ev, $this->req);
            $recs++;
            if ($i < 2) {
                $clin->validate($ortho, $childO, $clin->create($ortho, $childO, 'BILAN', ['title' => 'Bilan du trimestre', 'text' => 'Évolution favorable de la communication fonctionnelle (bilan d\'exemple).', 'period_start' => gmdate('Y-m-d', strtotime('-90 days')), 'period_end' => gmdate('Y-m-d')], $this->req), $this->req);
                $recs++;
            }
            // projet personnalisé d'accompagnement
            $ppaUuid = $ppa->createDraft($educ, $child, ['start_date' => gmdate('Y-m-d', strtotime('-30 days')), 'review_date' => gmdate('Y-m-d', strtotime('+150 days')), 'summary' => 'Favoriser la communication et l\'autonomie dans les routines (projet d\'exemple).'], $this->req);
            $ppa->addObjective($educ, $child, $ppaUuid, ['domain' => 'COMMUNICATION', 'description' => 'Demander un objet avec une image ou un geste.', 'target_date' => gmdate('Y-m-d', strtotime('+90 days')), 'parent_visible_text' => 'Apprendre à demander ce qu\'il veut.'], $this->req);
            $ppa->addObjective($educ, $child, $ppaUuid, ['domain' => 'AUTONOMIE', 'description' => 'S\'habiller avec une aide verbale seulement.', 'target_date' => gmdate('Y-m-d', strtotime('+120 days')), 'parent_visible_text' => 'Gagner en autonomie à l\'habillage.'], $this->req);
            $ppa->activate($this->as('rp')->can('ppa.validate') ? $this->as('rp') : $root, $child, $ppaUuid, $this->req);
            $plans++;
        }

        // comptes rendus de séance : rédigés par l'orthophoniste, soumis, relus par la direction (≠ auteur), 2 partagés aux parents
        $sessions = $this->db->all(
            "SELECT s.uuid AS su, c.uuid AS cu FROM therapy_sessions s JOIN session_participants p ON p.session_id = s.id JOIN children c ON c.id = p.child_id
             WHERE s.therapist_id = ? AND s.kind = 'INDIVIDUELLE' ORDER BY s.starts_at LIMIT 4",
            [$ortho->id]
        );
        foreach ($sessions as $k => $s) {
            $childO = $acc->enter($ortho, $s['cu'])['child'];
            $rid = $clin->create($ortho, $childO, 'SEANCE', [
                'title' => 'Séance d\'orthophonie', 'session' => $s['su'], 'text' => 'Séance calme, bonne coopération (compte rendu d\'exemple).',
                'objectives' => 'Désigner des images du quotidien.', 'activities' => 'Jeu de lotos, imagier.', 'participation' => 'Participation active.',
                'progress' => 'Désigne 6 images sur 8.', 'difficulties' => 'Fatigue en fin de séance.', 'recommendations' => 'Refaire le jeu à la maison.', 'next_objectives' => 'Associer image et mot.',
            ], $this->req);
            $clin->submit($ortho, $childO, $rid, $this->req);
            $ctx = $acc->enter($root, $s['cu']);
            $clin->review($root, $ctx, $rid, true, 'Relu, conforme.', $this->req);
            $recs++;
            if ($k < 2) {
                $clin->setParentSharing($ortho, $childO, $rid, true, 'Partage du point de séance avec la famille (exemple)', $this->req);
            }
        }

        // rendez-vous (futurs) : réunions parents, bilans, synthèse d'équipe
        $nAppt = 0;
        $rooms = $this->db->all('SELECT uuid FROM rooms WHERE is_active = 1 ORDER BY id');
        $next = new \DateTimeImmutable('next tuesday', new \DateTimeZone('Africa/Abidjan'));
        foreach (array_slice($kids, 0, 4) as $i => $kid) {
            $day = $next->modify('+' . ($i * 2) . ' days')->format('Y-m-d');
            $appt->create($root, ['antenne' => $this->antenne, 'kind' => $i % 2 === 0 ? 'REUNION_PARENTS' : 'BILAN', 'child' => $kid['uuid'], 'room' => $rooms[1]['uuid'],
                'starts_at' => $day . ' 15:00', 'ends_at' => $day . ' 15:45', 'participants' => [$this->uuidOf('educ'), $this->uuidOf('ortho')]], $this->req);
            $nAppt++;
        }
        $appt->create($root, ['antenne' => $this->antenne, 'kind' => 'SYNTHESE_EQUIPE', 'room' => $rooms[1]['uuid'], 'starts_at' => $next->modify('+7 days')->format('Y-m-d') . ' 10:00',
            'ends_at' => $next->modify('+7 days')->format('Y-m-d') . ' 11:30', 'participants' => [$this->uuidOf('educ'), $this->uuidOf('ortho'), $this->uuidOf('psychomot'), $this->uuidOf('rp')]], $this->req);
        $nAppt++;

        // congé du personnel : demande puis décision de la direction
        $from = $next->modify('+14 days')->format('Y-m-d');
        $lv = $leave->request($this->as('ens2'), ['from_date' => $from, 'to_date' => $next->modify('+16 days')->format('Y-m-d'), 'kind' => 'CONGE'], $this->req);
        $leave->decide($root, $lv, true, $this->req);
        $lv2 = $leave->request($this->as('psychomot'), ['from_date' => $next->modify('+21 days')->format('Y-m-d'), 'to_date' => $next->modify('+22 days')->format('Y-m-d'), 'kind' => 'FORMATION'], $this->req);

        return ['écrits cliniques' => $recs, 'PPA' => $plans, 'rendez-vous' => $nAppt, 'congés' => 2];
    }

    // ------------------------------------------------------------------ activités

    /** @return array<string,int> */
    private function activities(): array
    {
        $root = $this->as('root');
        $leisure = $this->c->get(LeisureService::class);
        $support = $this->c->get(SupportService::class);
        $coaching = $this->c->get(CoachingService::class);
        $workshops = $this->c->get(CoachingWorkshopService::class);
        $billing = $this->c->get(BillingService::class);
        $kids = $this->enrolled();
        $year = (string) $this->db->value('SELECT uuid FROM school_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
        $payer = (string) $this->db->value('SELECT uuid FROM payers WHERE is_active = 1 ORDER BY id LIMIT 1');
        $svc = $billing->createService($root, ['code' => 'ACT_DEMO', 'label' => 'Activités et formations (exemple)', 'category' => 'ACTIVITE'], $this->req);
        $d = static fn (string $mod): string => gmdate('Y-m-d', strtotime($mod));

        // loisirs : une sortie passée (appel fait), une fête à venir (payante)
        $past = $leisure->create($root, ['antenne' => $this->antenne, 'title' => 'Sortie au jardin botanique', 'kind' => 'SORTIE', 'event_date' => $d('today'), 'start_time' => '09:00', 'end_time' => '13:00',
            'location' => 'Jardin botanique (exemple)', 'description' => 'Promenade encadrée et pique-nique.', 'capacity' => '15', 'fee' => '0', 'needs_authorization' => '1'], $this->req);
        $fete = $leisure->create($root, ['antenne' => $this->antenne, 'title' => 'Fête de fin d\'année', 'kind' => 'FETE', 'event_date' => $d('+20 days'), 'start_time' => '10:00', 'end_time' => '15:00',
            'location' => 'Cour du centre', 'description' => 'Spectacle, jeux et goûter.', 'capacity' => '40', 'fee' => '5000', 'needs_authorization' => '1'], $this->req);
        foreach ([$past, $fete] as $ev) {
            $leisure->assignStaff($root, $ev, $this->uuidOf('educ'), $this->req);
            $leisure->assignStaff($root, $ev, $this->uuidOf('ens1'), $this->req);
        }
        $regs = 0;
        foreach (array_slice($kids, 0, 6) as $kid) {
            $leisure->register($root, $past, $kid['uuid'], $this->req);
            $regs++;
        }
        foreach (array_slice($kids, 0, 4) as $kid) {
            $leisure->register($root, $fete, $kid['uuid'], $this->req);
            $regs++;
        }
        $statuses = [];
        foreach ($this->db->all("SELECT r.uuid, r.child_id FROM leisure_registrations r JOIN leisure_events e ON e.id = r.event_id WHERE e.uuid = ? AND r.status = 'INSCRIT' ORDER BY r.id", [$past]) as $i => $r) {
            $link = (string) $this->db->value('SELECT uuid FROM child_guardians WHERE child_id = ? AND valid_to IS NULL AND has_parental_authority = 1 ORDER BY id LIMIT 1', [$r['child_id']]);
            $leisure->authorize($root, $r['uuid'], $i === 5 ? 'REFUSEE' : 'OBTENUE', $link, $this->req);
            $statuses[$r['uuid']] = $i === 5 ? 'ABSENT' : ($i === 4 ? 'ABSENT' : 'PRESENT');
        }
        $leisure->record($this->as('educ'), $past, $statuses, $this->req);
        $firstFete = (string) $this->db->value("SELECT r.uuid FROM leisure_registrations r JOIN leisure_events e ON e.id = r.event_id WHERE e.uuid = ? AND r.status = 'INSCRIT' ORDER BY r.id LIMIT 1", [$fete]);
        $leisure->bill($root, $firstFete, $svc, $payer, $this->req);

        // soutien scolaire : deux ateliers, séances passées avec appel, objectifs dont un partagé
        $sg = [];
        foreach ([['Atelier lecture', 'Français', 'ens1'], ['Atelier calcul', 'Mathématiques', 'ens2']] as [$name, $subject, $teacher]) {
            $g = $support->createGroup($root, ['antenne' => $this->antenne, 'school_year' => $year, 'name' => $name, 'subject' => $subject, 'capacity' => '8'], $this->req);
            $support->assignStaff($root, $g, $this->uuidOf($teacher), $this->req);
            $sg[] = [$g, $teacher];
        }
        $sessions = 0;
        foreach ($sg as $gi => [$g, $teacher]) {
            $members = array_slice($kids, $gi * 3, 4);
            foreach ($members as $kid) {
                $support->addMember($root, $g, $kid['uuid'], $this->req);
            }
            foreach ([-6, -3] as $off) {
                $s = $support->addSession($this->as($teacher), $g, ['session_date' => $d("$off days"), 'start_time' => '14:00', 'end_time' => '15:00', 'topic' => 'Révision des sons et des chiffres'], $this->req);
                $st = [];
                foreach ($members as $mi => $kid) {
                    $st[$kid['uuid']] = $mi === 3 && $off === -3 ? 'ABSENT' : 'PRESENT';
                }
                $support->record($this->as($teacher), $s, $st, $this->req);
                $sessions++;
            }
            $support->addSession($this->as($teacher), $g, ['session_date' => $d('+4 days'), 'start_time' => '14:00', 'end_time' => '15:00', 'topic' => 'Jeux de lecture'], $this->req);
            $sessions++;
            foreach (array_slice($members, 0, 2) as $kid) {
                $support->addObjective($this->as($teacher), $g, $kid['uuid'], 'Lire un mot de trois lettres sans aide (objectif d\'exemple).', $this->req);
            }
        }
        $obj = (string) $this->db->value('SELECT uuid FROM support_objectives ORDER BY id LIMIT 1');
        $support->shareObjective($root, $obj, true, 'Information utile à la famille pour le travail à la maison', $this->req);

        // coaching parental : accompagnements et formation parentale
        $cases = 0;
        foreach (array_slice($kids, 0, 3) as $i => $kid) {
            $c = $coaching->open($root, $kid['uuid'], $this->uuidOf($i === 0 ? 'rp' : 'educ'), 'Accompagner la famille dans les routines du soir (objectif d\'exemple).', $this->req);
            $coachActor = $this->as($i === 0 ? 'rp' : 'educ');
            $coaching->addNote($coachActor, $c, $d('today'), 'ENTRETIEN', 'Entretien avec la famille : routines du coucher, besoins exprimés (note d\'exemple).', $this->req);
            $cases++;
        }
        $cn = (string) $this->db->value('SELECT uuid FROM coaching_notes ORDER BY id LIMIT 1');
        $coaching->shareNote($root, $cn, true, 'Conseils à partager avec la famille', $this->req);
        $w = $workshops->create($root, ['antenne' => $this->antenne, 'title' => 'Comprendre la communication de mon enfant', 'theme' => 'Communication', 'trainer' => $this->uuidOf('rp'),
            'workshop_date' => $d('today'), 'start_time' => '16:00', 'end_time' => '18:00', 'location' => 'Salle Arc-en-ciel', 'capacity' => '20', 'fee' => '0', 'connection_url' => ''], $this->req);
        $w2 = $workshops->create($root, ['antenne' => $this->antenne, 'title' => 'Gérer les crises à la maison', 'theme' => 'Comportement', 'trainer' => $this->uuidOf('educ'),
            'workshop_date' => $d('+12 days'), 'start_time' => '16:00', 'end_time' => '18:00', 'location' => 'Salle Calme', 'capacity' => '20', 'fee' => '3000', 'connection_url' => ''], $this->req);
        $guardians = $this->db->all("SELECT DISTINCT g.uuid, g.id FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id AND cg.valid_to IS NULL JOIN children c ON c.id = cg.child_id AND c.status = 'INSCRIT' ORDER BY g.id LIMIT 5");
        foreach ($guardians as $g) {
            $workshops->register($root, $w, $g['uuid'], $this->req);
        }
        foreach (array_slice($guardians, 0, 3) as $g) {
            $workshops->register($root, $w2, $g['uuid'], $this->req);
        }
        $st = [];
        foreach ($this->db->all("SELECT r.uuid FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE w.uuid = ? AND r.status = 'INSCRIT' ORDER BY r.id", [$w]) as $i => $r) {
            $st[$r['uuid']] = $i === 4 ? 'ABSENT' : 'PRESENT';
        }
        $workshops->record($root, $w, $st, $this->req);

        return ['loisirs inscriptions' => $regs, 'séances de soutien' => $sessions, 'coaching' => $cases + 2];
    }

    // ------------------------------------------------------------------ écoles partenaires

    /** @return array<string,int> */
    private function schools(): array
    {
        $root = $this->as('root');
        $svc = $this->c->get(InterventionService::class);
        $rep = $this->c->get(InterventionReportService::class);
        $kids = $this->enrolled();
        $d = static fn (string $mod): string => gmdate('Y-m-d', strtotime($mod));
        $partners = [];
        foreach ([['École primaire Les Palmiers (exemple)', 'PRIMAIRE', 'Mme Kouadio (fictive)'], ['Crèche Petits Pas (exemple)', 'CRECHE', 'M. Yao (fictif)']] as [$name, $kind, $contact]) {
            $partners[] = $svc->createPartner($root, ['antenne' => $this->antenne, 'name' => $name, 'kind' => $kind, 'city' => 'Abidjan', 'contact_name' => $contact, 'contact_phone' => '+225 00 00 00 00 00', 'contact_email' => ''], $this->req);
        }
        $missions = 0;
        // mission réalisée (rapport relu et partagé), mission réalisée (rapport en brouillon), mission à venir
        $m1 = $svc->createMission($root, ['antenne' => $this->antenne, 'partner' => $partners[0], 'title' => 'Observation en classe et conseils à l\'équipe', 'mission_date' => $d('today'), 'start_time' => '08:00', 'end_time' => '10:00', 'objective' => 'Accompagner l\'inclusion d\'un élève (mission d\'exemple).'], $this->req);
        $m2 = $svc->createMission($root, ['antenne' => $this->antenne, 'partner' => $partners[1], 'title' => 'Sensibilisation des auxiliaires', 'mission_date' => $d('today'), 'start_time' => '14:00', 'end_time' => '15:30', 'objective' => 'Présenter les bonnes pratiques d\'accueil.'], $this->req);
        $m3 = $svc->createMission($root, ['antenne' => $this->antenne, 'partner' => $partners[0], 'title' => 'Suivi trimestriel', 'mission_date' => $d('+15 days'), 'start_time' => '09:00', 'end_time' => '11:00', 'objective' => 'Faire le point avec l\'enseignante.'], $this->req);
        $missions = 3;
        $svc->addChild($root, $m1, $kids[0]['uuid'], $this->req);
        foreach ([$m1, $m2] as $m) {
            $svc->assignStaff($root, $m, $this->uuidOf('educ'), $this->req);
            $svc->markDone($this->as('educ'), $m, $this->req);
        }
        $svc->assignStaff($root, $m3, $this->uuidOf('educ'), $this->req);
        $content = ['summary' => 'Échange avec l\'enseignante et observation de deux temps de classe.', 'observations' => 'L\'élève participe aux activités de groupe avec un adulte référent.', 'followup' => 'Nouvelle visite dans trois semaines.'];
        foreach ([$m1, $m2] as $i => $m) {
            $rep->save($this->as('educ'), $m, $content, $this->req);
            if ($i === 0) {
                $rep->submit($this->as('educ'), $m, $this->req);
                $rep->validate($this->as('rp'), $m, $this->req);
                $rep->share($root, $m, true, 'Extrait utile à la famille (exemple)', $this->req);
            }
        }
        return ['partenaires' => 2, 'missions' => $missions];
    }

    // ------------------------------------------------------------------ formation AESH

    /** @return array<string,int> */
    private function aesh(): array
    {
        $root = $this->as('root');
        $svc = $this->c->get(AeshService::class);
        $teach = $this->c->get(AeshTeachingService::class);
        $ass = $this->c->get(AeshAssessmentService::class);
        $billing = $this->c->get(BillingService::class);
        $d = static fn (string $mod): string => gmdate('Y-m-d', strtotime($mod));
        $co = $svc->createCohort($root, ['antenne' => $this->antenne, 'name' => 'Vague AESH (exemple)', 'start_date' => $d('-30 days'), 'end_date' => $d('+90 days'), 'capacity' => '12', 'fee' => '150000'], $this->req);
        $teach->addCourse($root, $co, ['title' => 'Comprendre l\'autisme et les troubles du neurodéveloppement', 'hours' => '20', 'trainer' => $this->uuidOf('formateur')], $this->req);
        $teach->addCourse($root, $co, ['title' => 'Accompagner l\'élève en classe', 'hours' => '30', 'trainer' => $this->uuidOf('formateur')], $this->req);
        $names = [['Bamba', 'Aline'], ['Coulibaly', 'Serge'], ['Diomandé', 'Carine'], ['Ettien', 'Paul'], ['Fadiga', 'Nadia']];
        $enr = [];
        foreach ($names as $i => [$last, $first]) {
            $cand = $svc->createCandidate($this->as('secretariat'), ['antenne' => $this->antenne, 'last_name' => $last . ' (exemple)', 'first_name' => $first, 'phone' => sprintf('+225 00 00 02 %02d %02d', $i, $i), 'email' => '', 'birth_date' => '1995-05-1' . $i, 'notes' => 'Candidature fictive.'], $this->req);
            $e = $svc->apply($root, $co, $cand, $this->req);
            if ($i < 4) {
                $svc->decide($root, $e, true, '', $this->req);
                $enr[] = $e;
            } else {
                $svc->decide($root, $e, false, 'Dossier incomplet (exemple)', $this->req);
            }
        }
        $sessions = 0;
        $fm = $this->as('formateur');
        foreach ([-9, -7, -2] as $off) {
            $s = $teach->addSession($root, $co, ['session_date' => $d("$off days"), 'start_time' => '08:00', 'end_time' => '12:00', 'room' => 'Salle de formation'], $this->req);
            $st = [];
            foreach ($enr as $i => $e) {
                $st[$e] = ($i + $off) % 5 === 0 ? 'ABSENT' : 'PRESENT';
            }
            $teach->record($fm, $s, $st, $this->req);
            $sessions++;
        }
        $teach->addSession($root, $co, ['session_date' => $d('+5 days'), 'start_time' => '08:00', 'end_time' => '12:00', 'room' => 'Salle de formation'], $this->req);
        $a1 = $ass->addAssessment($fm, $co, ['title' => 'Contrôle 1', 'kind' => 'CONTROLE', 'assess_date' => $d('-5 days'), 'max_score' => '20', 'weight' => '1'], $this->req);
        $a2 = $ass->addAssessment($fm, $co, ['title' => 'Examen de fin de module', 'kind' => 'EXAMEN', 'assess_date' => $d('today'), 'max_score' => '20', 'weight' => '2'], $this->req);
        foreach ([$a1 => [14, 12, 16, 9], $a2 => [13, 15, 17, 8]] as $a => $marks) {
            $scores = [];
            foreach ($enr as $i => $e) {
                $scores[$e] = (string) $marks[$i];
            }
            $ass->saveGrades($fm, $a, $scores, $this->req);
        }
        // stage et soutenance pour les trois premiers apprenants ; résultat proposé puis validé par une autre personne
        $validated = 0;
        foreach (array_slice($enr, 0, 3) as $i => $e) {
            $ass->addInternship($root, $e, ['structure_name' => 'École Les Palmiers (exemple)', 'tutor_name' => 'Tuteur fictif', 'start_date' => $d('-25 days'), 'end_date' => $d('-5 days')], $this->req);
            $iu = (string) $this->db->value('SELECT i.uuid FROM aesh_internships i JOIN aesh_enrollments en ON en.id = i.enrollment_id WHERE en.uuid = ? ORDER BY i.id DESC LIMIT 1', [$e]);
            $ass->updateInternship($fm, $iu, ['status' => 'TERMINE', 'evaluation_score' => (string) (13 + $i), 'report_submitted_on' => $d('-4 days'), 'defense_date' => $d('-2 days'), 'defense_score' => (string) (12 + $i)], $this->req);
            $ass->propose($this->as('rp'), $e, $this->req);
            $ass->validate($root, $e, $this->req);
            $validated++;
            if ($i === 0) {
                $ass->issueCertificate($root, $e, $this->req);
            }
        }
        $svc->addMaterial($root, $co, 'Guide de l\'accompagnant (exemple)', 'https://example.test/guide-aesh', $this->req);
        $svc->bill($root, $enr[0], (string) $billing->createService($root, ['code' => 'FORM_DEMO', 'label' => 'Formation AESH (exemple)', 'category' => 'FORMATION'], $this->req), $this->req);
        return ['apprenants AESH' => count($enr), 'résultats validés' => $validated, 'séances AESH' => $sessions];
    }

    // ------------------------------------------------------------------ internat

    /** @return array<string,int> */
    private function boarding(): array
    {
        $root = $this->as('root');
        $svc = $this->c->get(BoardingService::class);
        $rep = $this->c->get(BoardingReportService::class);
        $staff = $this->c->get(BoardingStaffService::class);
        $act = $this->c->get(BoardingActivityService::class);
        $bill = $this->c->get(BoardingBillingService::class);
        $billing = $this->c->get(BillingService::class);
        $kids = array_slice($this->enrolled(), 2, 3);
        $d = static fn (string $mod): string => gmdate('Y-m-d', strtotime($mod));
        $adm = [];
        foreach ($kids as $kid) {
            $adm[] = $svc->admit($root, ['child' => $kid['uuid'], 'start_date' => $d('-20 days'), 'notes' => 'Admission d\'exemple.'], $this->req);
        }
        $sv = $this->as('surveillant');
        $nurse = $this->as('infirmier');
        $entries = 0;
        $first = null;
        foreach ($adm as $i => $a) {
            foreach ([['REPAS', 'Dîner pris en autonomie avec une aide pour la découpe.'], ['SOMMEIL', 'Endormissement vers 20 h 30, nuit calme.'], ['ACTIVITE', 'Jeux de construction et dessin en groupe.']] as [$k, $t]) {
                $e = $svc->addEntry($sv, $a, ['kind' => $k, 'text' => $t, 'entry_date' => $d('-1 days')], $this->req);
                $first ??= $e;
                $entries++;
            }
            if ($i === 0) {
                $svc->addEntry($sv, $a, ['kind' => 'TRANSMISSION', 'text' => 'À surveiller : fatigue après l\'activité de l\'après-midi.', 'entry_date' => $d('today')], $this->req);
                $svc->addEntry($nurse, $a, ['kind' => 'SANTE', 'text' => 'Contrôle de routine, rien à signaler (donnée d\'exemple).', 'entry_date' => $d('today')], $this->req);
                $entries += 2;
            }
        }
        $svc->setShare($root, $first, true, 'Information de vie quotidienne à transmettre à la famille', $this->req);
        // appel du soir des trois derniers jours
        $nights = 0;
        foreach ([-3, -2, -1] as $off) {
            $sheet = $svc->nightSheet($sv, $d("$off days"));
            $st = [];
            foreach ($sheet as $i => $row) {
                $st[$row['uuid']] = $i === 2 && $off === -2 ? 'PERMISSION' : 'PRESENT';
            }
            $nights += $svc->recordNights($sv, $d("$off days"), $st, $this->req);
        }
        // personnel et activités
        foreach ([-1, 0, 1, 2] as $off) {
            $staff->assign($root, ['antenne' => $this->antenne, 'user' => $this->uuidOf('surveillant'), 'shift_date' => $d("$off days"), 'shift_type' => $off % 2 === 0 ? 'NUIT' : 'JOUR'], $this->req);
        }
        $act->create($root, ['antenne' => $this->antenne, 'title' => 'Soirée contes et musique', 'activity_date' => $d('+3 days'), 'start_time' => '18:00', 'end_time' => '19:30', 'leader' => $this->uuidOf('surveillant'), 'description' => 'Lecture d\'un conte et chansons.'], $this->req);
        // rapport aux parents : rédigé, relu par un autre, publié
        $r = $rep->create($this->as('educ'), $adm[0], ['period_start' => $d('-14 days'), 'period_end' => $d('-1 days'), 'summary' => 'Bonne adaptation à la vie en groupe (rapport d\'exemple).', 'progress' => 'Plus d\'autonomie au repas.', 'difficulties' => 'Endormissement parfois long.', 'recommendations' => 'Garder la même routine du soir à la maison.'], $this->req);
        $rep->submit($this->as('educ'), $r, $this->req);
        $rep->review($root, $r, true, '', $this->req);
        $rep->publish($root, $r, true, 'Compte rendu remis à la famille (exemple)', $this->req);
        // facturation internat
        $year = (string) $this->db->value('SELECT uuid FROM school_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
        $isvc = $billing->createService($root, ['code' => 'INT_DEMO', 'label' => 'Internat - forfait mensuel (exemple)', 'category' => 'INTERNAT'], $this->req);
        $billing->setTariff($root, $isvc, $year, $this->antenne, '120000', $this->req);
        $payer = (string) $this->db->value('SELECT uuid FROM payers WHERE is_active = 1 ORDER BY id LIMIT 1');
        $bill->configure($root, ['admission' => $adm[0], 'mode' => 'FORFAIT', 'payer' => $payer, 'service' => $isvc, 'unit_price' => ''], $this->req);
        $bill->generate($root, $this->antenne, gmdate('Y-m', strtotime('first day of last month')), $this->req);
        return ['internat enfants' => count($adm), 'internat entrées' => $entries, 'nuits' => $nights];
    }

    // ------------------------------------------------------------------ transport, cantine, paie, dépenses

    /** @return array<string,int> */
    private function finance(): array
    {
        $root = $this->as('root');
        $compta = $this->as('compta');
        $billing = $this->c->get(BillingService::class);
        $subs = $this->c->get(SubscriptionService::class);
        $payroll = $this->c->get(PayrollService::class);
        $exp = $this->c->get(ExpenseService::class);
        $pay = $this->c->get(PaymentService::class);
        $year = (string) $this->db->value('SELECT uuid FROM school_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
        $d = static fn (string $mod): string => gmdate('Y-m-d', strtotime($mod));
        $kids = array_slice($this->enrolled(), 0, 6);

        // encaissements complémentaires : les factures émises sont soldées pour disposer d'une trésorerie réaliste
        $cash = (string) $this->db->value("SELECT uuid FROM financial_accounts ORDER BY id LIMIT 1");
        foreach ($this->db->all("SELECT i.uuid, i.total - i.paid_total AS due, p.uuid AS payer FROM invoices i JOIN payers p ON p.id = i.payer_id WHERE i.status IN ('EMISE', 'PARTIELLE') AND i.total > i.paid_total ORDER BY i.id") as $inv) {
            $p = $pay->record($compta, ['payer' => $inv['payer'], 'account' => $cash, 'method' => 'ESPECES', 'amount' => (string) $inv['due']], $this->req);
            $pay->allocate($compta, $p, $inv['uuid'], (string) $inv['due'], $this->req);
        }

        // transport et restauration : abonnements puis brouillons de facture du mois précédent
        $tr = $billing->createService($root, ['code' => 'TRANS_DEMO', 'label' => 'Transport scolaire (exemple)', 'category' => 'TRANSPORT'], $this->req);
        $ca = $billing->createService($root, ['code' => 'CANT_DEMO', 'label' => 'Cantine (exemple)', 'category' => 'RESTAURATION'], $this->req);
        $billing->setTariff($root, $tr, $year, $this->antenne, '15000', $this->req);
        $billing->setTariff($root, $ca, $year, $this->antenne, '20000', $this->req);
        $nSub = 0;
        foreach ($kids as $i => $kid) {
            $payer = (string) $this->db->value('SELECT p.uuid FROM payers p JOIN invoices i ON i.payer_id = p.id JOIN invoice_lines l ON l.invoice_id = i.id JOIN children c ON c.id = l.child_id WHERE c.uuid = ? LIMIT 1', [$kid['uuid']]);
            if ($payer === '') {
                continue;
            }
            if ($i < 4) {
                $subs->create($this->as('transport'), ['service' => $tr, 'child' => $kid['uuid'], 'payer' => $payer, 'start_date' => $d('-60 days'), 'unit_price' => ''], $this->req);
                $nSub++;
            }
            if ($i % 2 === 0) {
                $subs->create($this->as('restauration'), ['service' => $ca, 'child' => $kid['uuid'], 'payer' => $payer, 'start_date' => $d('-60 days'), 'unit_price' => ''], $this->req);
                $nSub++;
            }
        }
        $prev = gmdate('Y-m', strtotime('first day of last month'));
        $subs->generate($root, $this->antenne, $prev, $this->req);

        // contrats et paie du mois précédent : préparation (comptable), validation (autre personne), paiement
        foreach ([['educ', 'Éducateur spécialisé', '100000'], ['ortho', 'Orthophoniste', '120000'], ['ens1', 'Enseignant', '90000']] as [$u, $pos, $sal]) {
            $payroll->createContract($root, ['user' => $this->uuidOf($u), 'antenne' => $this->antenne, 'contract_type' => 'CDI', 'position' => $pos, 'base_salary' => $sal, 'start_date' => $d('-180 days'), 'end_date' => ''], $this->req);
        }
        $run = $payroll->createRun($compta, $this->antenne, $prev, $this->req);
        $payroll->validate($root, $run, $this->req);
        $payroll->pay($compta, $run, $cash, $this->req);

        // dépenses : fournisseur, demande, approbation par une autre personne, paiement
        $sup = $exp->createSupplier($compta, ['antenne' => $this->antenne, 'name' => 'Papeterie Centrale (exemple)', 'contact' => '+225 00 00 00 00 00'], $this->req);
        $e1 = $exp->request($compta, ['antenne' => $this->antenne, 'supplier' => $sup, 'category' => 'FOURNITURES', 'description' => 'Fournitures pédagogiques (exemple)', 'amount' => '35000', 'expense_date' => $d('-3 days'), 'reference' => 'FA-EX-001'], $this->req);
        $exp->decide($root, $e1, true, '', $this->req);
        $exp->pay($compta, $e1, ['amount' => '35000', 'account' => $cash], $this->req);
        $e2 = $exp->request($compta, ['antenne' => $this->antenne, 'supplier' => $sup, 'category' => 'AUTRES_ACHATS', 'description' => 'Matériel de motricité (exemple)', 'amount' => '60000', 'expense_date' => $d('today'), 'reference' => 'FA-EX-002'], $this->req);
        $exp->decide($root, $e2, true, '', $this->req);
        $exp->request($compta, ['antenne' => $this->antenne, 'supplier' => $sup, 'category' => 'LOCATION', 'description' => 'Loyer du mois (exemple)', 'amount' => '200000', 'expense_date' => $d('today'), 'reference' => 'LO-EX-003'], $this->req);
        return ['abonnements' => $nSub, 'contrats' => 3, 'dépenses' => 3];
    }

    // ------------------------------------------------------------------ Espace Parents

    /** @return array<string,int> */
    private function portal(): array
    {
        $root = $this->as('root');
        $access = $this->c->get(PortalAccess::class);
        $msg = $this->c->get(MessagingService::class);
        $reqs = $this->c->get(PortalRequestService::class);
        $threads = 0;
        $requests = 0;
        foreach ($this->db->all("SELECT u.id, u.email FROM users u WHERE u.user_type = 'GUARDIAN' AND u.email LIKE 'parent%.demo@example.test' ORDER BY u.id") as $i => $u) {
            $child = $this->db->one("SELECT c.uuid FROM children c JOIN child_guardians cg ON cg.child_id = c.id AND cg.valid_to IS NULL JOIN guardians g ON g.id = cg.guardian_id WHERE g.user_id = ? ORDER BY c.id LIMIT 1", [$u['id']]);
            if ($child === null) {
                continue;
            }
            $link = $access->link((int) $u['id'], (string) $child['uuid']);
            $t = $msg->open($link, (int) $u['id'], ['service' => $i % 2 === 0 ? 'SECRETARIAT' : 'PEDAGOGIE', 'subject' => 'Question sur l\'emploi du temps', 'body' => 'Bonjour, pouvons-nous avoir les horaires de la semaine prochaine ? (message d\'exemple)'], $this->req);
            $thread = $msg->threadForStaff($root, $t);
            $msg->staffReply($root, $thread, 'Bonjour, les horaires sont consultables dans votre espace. Bonne journée (réponse d\'exemple).', $this->req);
            $threads++;
            $rq = $reqs->create($link, (int) $u['id'], ['kind' => 'ATTESTATION', 'subject' => 'Attestation d\'inscription', 'message' => 'Nous avons besoin d\'une attestation d\'inscription (demande d\'exemple).', 'preferred_at' => ''], $this->req);
            if ($i === 0) {
                $reqs->handle($root, $rq, 'TRAITEE', 'Attestation disponible au secrétariat (réponse d\'exemple).', $this->req);
            }
            $requests++;
        }
        return ['fils de messagerie' => $threads, 'demandes parents' => $requests];
    }
}
