<?php
declare(strict_types=1);

namespace App\Controllers\Children;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\DocumentService;

final class DocumentController extends BaseController
{
    public function upload(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(DocumentService::class)->store($this->actor($r), $uuid, $r->files['file'] ?? null, $r->post, $r);
            $this->flash('success', 'Document enregistré (chiffré).');
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->redirect("/children/$uuid");
    }

    public function download(Request $r): Response
    {
        $d = $this->c->get(DocumentService::class)->read($this->actor($r), $r->params['uuid'], $r->params['item'], $r);
        $name = (string) $d['meta']['original_name'];
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'document';
        return new Response(200, $d['bytes'], [
            'Content-Type' => $d['meta']['mime'], 'Content-Length' => (string) strlen($d['bytes']), 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name),
        ]);
    }

    public function delete(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        $this->c->get(DocumentService::class)->delete($this->actor($r), $uuid, $r->params['item'], $r);
        $this->flash('success', 'Document supprimé (archivage chiffré conservé selon la politique de rétention).');
        return $this->redirect("/children/$uuid");
    }
}
