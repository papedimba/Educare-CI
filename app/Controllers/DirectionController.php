<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ClinicalService;
use App\Services\DirectionDashboardService;

final class DirectionController extends BaseController
{
    public function index(Request $r): Response
    {
        $preset = in_array($r->str('preset'), ['week', 'month', 'quarter', 'year'], true) ? $r->str('preset') : 'month';
        $ref = $r->str('ref') !== '' ? $r->str('ref') : gmdate('Y-m-d');
        [$from, $to] = ClinicalService::periodBounds($preset, $ref);
        $actor = $this->actor($r);
        return $this->view('direction', ['title' => 'Tableau de bord de direction', 'd' => $this->c->get(DirectionDashboardService::class)->indicators($actor, $from, $to), 'preset' => $preset, 'ref' => $ref, 'from' => $from, 'to' => $to]);
    }
}
