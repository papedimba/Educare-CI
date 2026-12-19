<?php
declare(strict_types=1);

namespace App\Controllers\Operations;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\BillingService;
use App\Services\SubscriptionService;

final class SubscriptionController extends BaseController
{
    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(SubscriptionService::class);
        $billing = $this->c->get(BillingService::class);
        $antennes = array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1));
        $sel = null;
        foreach ($antennes as $a) {
            if ($a['uuid'] === (string) ($r->query['antenne'] ?? '')) {
                $sel = $a;
            }
        }
        $sel ??= $antennes[0] ?? null;
        $services = $svc->services($actor);
        return $this->view('operations/subscriptions', [
            'title' => 'Abonnements transport et restauration', 'subs' => $svc->list($actor), 'services' => $services, 'antennes' => $antennes, 'sel' => $sel,
            'children' => $services !== [] && $sel ? $billing->childChoices($actor, (int) $sel['id']) : [], 'payers' => $services !== [] && $sel ? $billing->payers($actor, (int) $sel['id']) : [],
            'canBill' => $actor->can('billing.manage'),
        ]);
    }

    /** @param callable():mixed $fn */
    private function attempt(callable $fn, string $ok): Response
    {
        try {
            $r = $fn();
            $this->flash('success', is_string($r) && $r !== '' ? $r : $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/operations/subscriptions');
    }

    public function store(Request $r): Response
    {
        return $this->attempt(function () use ($r) {
            $this->c->get(SubscriptionService::class)->create($this->actor($r), $r->post, $r);
        }, 'Abonnement enregistré.');
    }

    public function end(Request $r): Response
    {
        return $this->attempt(function () use ($r) {
            $this->c->get(SubscriptionService::class)->end($this->actor($r), $r->params['uuid'], (string) ($r->post['end_date'] ?? ''), $r);
        }, 'Abonnement terminé.');
    }

    public function generate(Request $r): Response
    {
        return $this->attempt(function () use ($r): string {
            $res = $this->c->get(SubscriptionService::class)->generate($this->actor($r), (string) ($r->post['antenne'] ?? ''), (string) ($r->post['period'] ?? ''), $r);
            return $res['lines'] . ' ligne(s) ajoutée(s) à ' . $res['drafts'] . ' nouveau(x) brouillon(s) de facture (à vérifier et émettre).' . ($res['skipped'] ? ' Ignorés : ' . implode(' ; ', $res['skipped']) : '');
        }, '');
    }
}
