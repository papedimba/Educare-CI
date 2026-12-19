<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AntenneRepository;
use App\Repositories\ChildRepository;
use App\Repositories\UserRepository;

final class DashboardController extends BaseController
{
    public function index(Request $r): Response
    {
        if (($this->user($r)['user_type'] ?? 'STAFF') === 'GUARDIAN') {
            return $this->redirect('/portal');
        }
        $actor = $this->actor($r);
        $stats = [];
        if ($actor->can('admin.antennes.view')) {
            $stats['antennes'] = count($this->c->get(AntenneRepository::class)->listInScope($actor->scope));
        }
        if ($actor->can('admin.users.view')) {
            $stats['users'] = $this->c->get(UserRepository::class)->search($actor->scope, '', 1, 0)['total'];
        }
        if ($actor->can('children.view')) {
            $byStatus = $this->c->get(ChildRepository::class)->countByStatus($actor->scope);
            $stats['children'] = array_sum($byStatus);
            $stats['inscrits'] = $byStatus['INSCRIT'] ?? 0;
            $stats['preinscrits'] = ($byStatus['PREINSCRIT'] ?? 0) + ($byStatus['EN_EVALUATION'] ?? 0) + ($byStatus['LISTE_ATTENTE'] ?? 0);
        }
        $antennes = array_column($this->c->get(AntenneRepository::class)->listInScope($actor->scope), 'name');
        return $this->view('dashboard', ['title' => 'Tableau de bord', 'stats' => $stats, 'antennes' => $antennes]);
    }
}
