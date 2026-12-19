<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\AntenneService;

final class AntenneController extends BaseController
{
    public function index(Request $r): Response
    {
        $rows = $this->c->get(AntenneRepository::class)->listInScope($this->actor($r)->scope);
        return $this->view('admin/antennes/index', ['title' => 'Antennes', 'rows' => $rows]);
    }

    public function create(Request $r): Response
    {
        if (!$this->actor($r)->scope->isAll()) {
            throw HttpException::forbidden();
        }
        return $this->view('admin/antennes/form', ['title' => 'Nouvelle antenne', 'a' => [], 'errors' => [], 'action' => '/admin/antennes']);
    }

    public function store(Request $r): Response
    {
        try {
            $this->c->get(AntenneService::class)->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('admin/antennes/form', ['title' => 'Nouvelle antenne', 'a' => $r->post, 'errors' => $e->errors, 'action' => '/admin/antennes'], 422);
        }
        $this->flash('success', 'Antenne créée.');
        return $this->redirect('/admin/antennes');
    }

    public function edit(Request $r): Response
    {
        $a = $this->c->get(AntenneRepository::class)->findByUuidInScope($r->params['uuid'], $this->actor($r)->scope) ?? throw HttpException::notFound();
        return $this->view('admin/antennes/form', ['title' => 'Modifier l\'antenne', 'a' => $a, 'errors' => [], 'action' => '/admin/antennes/' . $a['uuid']]);
    }

    public function update(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(AntenneService::class)->update($this->actor($r), $uuid, $r->post, $r);
        } catch (ValidationException $e) {
            $a = $this->c->get(AntenneRepository::class)->findByUuidInScope($uuid, $this->actor($r)->scope) ?? throw HttpException::notFound();
            return $this->view('admin/antennes/form', ['title' => 'Modifier l\'antenne', 'a' => $r->post + $a, 'errors' => $e->errors, 'action' => '/admin/antennes/' . $uuid], 422);
        }
        $this->flash('success', 'Antenne mise à jour.');
        return $this->redirect('/admin/antennes');
    }
}
