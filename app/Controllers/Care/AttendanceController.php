<?php
declare(strict_types=1);

namespace App\Controllers\Care;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\AttendanceService;

final class AttendanceController extends BaseController
{
    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(AttendanceService::class);
        $date = $r->str('date', gmdate('Y-m-d'));
        $group = $r->str('group');
        $sheet = null;
        if ($group !== '') {
            try {
                $sheet = $svc->sheet($actor, $group, $date);
            } catch (ValidationException $e) {
                $this->flash('danger', implode(' ', array_values($e->errors)));
            }
        }
        return $this->view('care/attendance', [
            'title' => 'Présences', 'groups' => $svc->groups($actor), 'sheet' => $sheet, 'group' => $group, 'date' => $date,
            'statuses' => AttendanceService::STATUSES, 'canTake' => $actor->can('attendance.take'),
        ]);
    }

    public function save(Request $r): Response
    {
        $group = $r->str('group');
        $date = $r->str('date');
        $status = is_array($r->post['status'] ?? null) ? $r->post['status'] : [];
        $late = is_array($r->post['late'] ?? null) ? $r->post['late'] : [];
        try {
            $this->c->get(AttendanceService::class)->save($this->actor($r), $group, $date, $status, $late, $r);
            $this->flash('success', 'Appel enregistré.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/school/attendance?' . http_build_query(['group' => $group, 'date' => $date]));
    }
}
