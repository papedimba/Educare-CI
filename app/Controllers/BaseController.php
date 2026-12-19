<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\Actor;

abstract class BaseController
{
    public function __construct(protected readonly Container $c)
    {
    }

    protected function session(): Session { return $this->c->get(Session::class); }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200, string $layout = 'layout'): Response
    {
        return Response::html($this->c->get(View::class)->render($template, $data, $layout), $status);
    }

    protected function redirect(string $to): Response
    {
        return Response::redirect($to);
    }

    protected function actor(Request $r): Actor
    {
        return $r->attr('actor');
    }

    /** @return array<string,mixed> */
    protected function user(Request $r): array
    {
        return $r->attr('user');
    }

    protected function flash(string $type, string $msg): void
    {
        $this->session()->flash($type, $msg);
    }
}
