<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class AuditController extends BaseController
{
    private const PER_PAGE = 50;

    public function index(Request $r): Response
    {
        $db = $this->c->get(Database::class);
        $scope = $this->actor($r)->scope;
        $page = max(1, (int) $r->input('page', 1));
        $where = ['1=1'];
        $params = [];
        if (!$scope->isAll()) {
            [$cond, $p] = $scope->sql('l.antenne_id'); // lignes sans antenne réservées au périmètre global
            $where[] = $cond;
            array_push($params, ...$p);
        }
        $action = $r->str('action');
        if ($action !== '') {
            $where[] = 'l.action LIKE ?';
            $params[] = addcslashes($action, '%_\\') . '%';
        }
        $w = implode(' AND ', $where);
        $total = (int) $db->value("SELECT COUNT(*) FROM audit_logs l WHERE $w", $params);
        $rows = $db->all(
            "SELECT l.*, u.display_name FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $w ORDER BY l.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $params
        );
        return $this->view('admin/audit', ['title' => 'Journal d\'audit', 'rows' => $rows, 'action' => $action, 'page' => $page, 'pages' => (int) max(1, ceil($total / self::PER_PAGE))]);
    }
}
