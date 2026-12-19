<?php
declare(strict_types=1);

namespace App\Controllers\Children;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Repositories\ChildRepository;
use App\Services\ChildService;
use App\Services\DocumentService;
use App\Services\GuardianService;
use App\Services\ReferenceService;

final class ChildController extends BaseController
{
    private const PER_PAGE = 25;

    /** Message unique pour les actions POST simples (redirection avec flash). */
    public static function firstError(ValidationException $e): string
    {
        return implode(' ', array_values($e->errors));
    }

    public function index(Request $r): Response
    {
        $page = max(1, (int) $r->input('page', 1));
        $q = $r->str('q');
        $status = $r->str('status');
        if ($status !== '' && !isset(ChildService::STATUSES[$status])) {
            $status = '';
        }
        $res = $this->c->get(ChildRepository::class)->search($this->actor($r)->scope, $q, $status, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        return $this->view('children/index', [
            'title' => 'Enfants', 'rows' => $res['rows'], 'total' => $res['total'], 'q' => $q, 'status' => $status, 'page' => $page,
            'pages' => (int) max(1, ceil($res['total'] / self::PER_PAGE)), 'statuses' => ChildService::STATUSES,
        ]);
    }

    /** @return array<string,mixed> */
    private function formCtx(Request $r): array
    {
        return ['antenneOptions' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($this->actor($r)->scope), static fn ($a) => (int) $a['is_active'] === 1))];
    }

    public function create(Request $r): Response
    {
        return $this->view('children/form', $this->formCtx($r) + ['title' => 'Nouvelle préinscription', 'ch' => [], 'errors' => [], 'action' => '/children', 'isNew' => true]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(ChildService::class)->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('children/form', $this->formCtx($r) + ['title' => 'Nouvelle préinscription', 'ch' => $r->post, 'errors' => $e->errors, 'action' => '/children', 'isNew' => true], 422);
        }
        $this->flash('success', 'Préinscription enregistrée.');
        return $this->redirect("/children/$uuid");
    }

    public function edit(Request $r): Response
    {
        $ch = $this->c->get(ChildRepository::class)->findByUuidInScope($r->params['uuid'], $this->actor($r)->scope) ?? throw HttpException::notFound();
        return $this->view('children/form', $this->formCtx($r) + ['title' => 'Modifier l\'identité', 'ch' => $ch, 'errors' => [], 'action' => '/children/' . $ch['uuid'], 'isNew' => false]);
    }

    public function update(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(ChildService::class)->update($this->actor($r), $uuid, $r->post, $r);
        } catch (ValidationException $e) {
            $ch = $this->c->get(ChildRepository::class)->findByUuidInScope($uuid, $this->actor($r)->scope) ?? throw HttpException::notFound();
            return $this->view('children/form', $this->formCtx($r) + ['title' => 'Modifier l\'identité', 'ch' => $r->post + $ch, 'errors' => $e->errors, 'action' => "/children/$uuid", 'isNew' => false], 422);
        }
        $this->flash('success', 'Identité mise à jour.');
        return $this->redirect("/children/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $repo = $this->c->get(ChildRepository::class);
        $ch = $repo->findByUuidInScope($r->params['uuid'], $actor->scope) ?? throw HttpException::notFound();
        $db = $this->c->get(Database::class);
        $db->insert('access_logs', ['user_id' => $actor->id, 'child_id' => $ch['id'], 'resource' => 'child.view', 'purpose' => null, 'ip' => $r->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);

        $guardians = $actor->can('children.guardians.view') ? $this->c->get(GuardianService::class) : null;
        $groups = $db->all(
            "SELECT g.uuid, g.name, y.label FROM classes_groups g JOIN school_years y ON y.id = g.school_year_id WHERE g.antenne_id = ? AND g.is_active = 1 ORDER BY y.start_date DESC, g.name",
            [$ch['current_antenne_id']]
        );
        $destinations = $actor->can('children.transfer.request')
            ? array_values(array_filter($db->all('SELECT uuid, name FROM antennes WHERE is_active = 1 AND id <> ? ORDER BY name', [$ch['current_antenne_id']])))
            : [];
        return $this->view('children/show', [
            'title' => $ch['first_name'] . ' ' . $ch['last_name'], 'ch' => $ch,
            'age' => (new \DateTimeImmutable($ch['birth_date']))->diff(new \DateTimeImmutable('today'))->y,
            'antenne' => $this->c->get(AntenneRepository::class)->findById((int) $ch['current_antenne_id']),
            'statuses' => ChildService::STATUSES, 'transitions' => ChildService::allowedTransitions($ch['status']),
            'history' => $repo->statusHistory((int) $ch['id']), 'enrollments' => $repo->enrollments((int) $ch['id']), 'transfers' => $repo->transfers((int) $ch['id']),
            'guardians' => $guardians?->listForChild((int) $ch['id']) ?? [], 'contacts' => $guardians?->emergencyContacts((int) $ch['id']) ?? [],
            'linkable' => ($guardians !== null && $actor->can('children.guardians.update')) ? $guardians->linkableGuardians($actor->scope) : [],
            'relationships' => GuardianService::RELATIONSHIPS,
            'documents' => $actor->can('children.documents.view') ? $this->c->get(DocumentService::class)->listForChild((int) $ch['id']) : [],
            'categories' => DocumentService::CATEGORIES,
            'years' => $this->c->get(ReferenceService::class)->schoolYears(), 'groups' => $groups, 'destinations' => $destinations,
        ]);
    }

    public function changeStatus(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(ChildService::class)->changeStatus($this->actor($r), $uuid, $r->str('to'), $r->str('reason'), $r);
            $this->flash('success', 'Statut mis à jour.');
        } catch (ValidationException $e) {
            $this->flash('danger', self::firstError($e));
        }
        return $this->redirect("/children/$uuid");
    }

    public function enroll(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(ChildService::class)->enroll($this->actor($r), $uuid, $r->str('school_year'), $r->str('group') ?: null, $r);
            $this->flash('success', 'Inscription enregistrée.');
        } catch (ValidationException $e) {
            $this->flash('danger', self::firstError($e));
        }
        return $this->redirect("/children/$uuid");
    }

    public function photo(Request $r): Response
    {
        $p = $this->c->get(DocumentService::class)->photo($this->actor($r), $r->params['uuid'], $r);
        if ($p === null) {
            throw HttpException::notFound();
        }
        return new Response(200, $p['bytes'], [
            'Content-Type' => $p['meta']['mime'], 'Content-Length' => (string) strlen($p['bytes']), 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
