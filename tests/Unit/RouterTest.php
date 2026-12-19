<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesUuidAndParams(): void
    {
        $r = new Router();
        $r->get('/admin/users/{uuid}', ['C', 'm']);
        $r->get('/admin/ref/{entity}/{uuid}', ['D', 'n']);
        $uuid = '123e4567-e89b-42d3-a456-426614174000';
        $m = $r->match('GET', "/admin/users/$uuid");
        $this->assertSame(['uuid' => $uuid], $m['params']);
        $m = $r->match('GET', "/admin/ref/rooms/$uuid");
        $this->assertSame(['entity' => 'rooms', 'uuid' => $uuid], $m['params']);
    }

    public function testRejectsNonUuidAndWrongMethod(): void
    {
        $r = new Router();
        $r->get('/admin/users/{uuid}', ['C', 'm']);
        $this->assertNull($r->match('GET', '/admin/users/12'));
        $this->assertNull($r->match('GET', '/admin/users/../etc'));
        $this->assertNull($r->match('POST', '/admin/users/123e4567-e89b-42d3-a456-426614174000'));
    }

    public function testStaticRouteBeatsParam(): void
    {
        $r = new Router();
        $r->get('/admin/users/new', ['C', 'create']);
        $r->get('/admin/users/{uuid}', ['C', 'edit']);
        $this->assertSame('create', $r->match('GET', '/admin/users/new')['handler'][1]);
    }
}
