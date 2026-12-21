<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HostPolicy;
use PHPUnit\Framework\TestCase;

final class HostPolicyTest extends TestCase
{
    private const P = 'cespsy.example.test';
    private const A = 'gw.cespsy.example.test';

    private function d(string $host, string $path): array
    {
        return HostPolicy::decide($host, $path, self::P, self::A);
    }

    public function testPublicHostServesSiteAndSendsEverythingElseToTheApp(): void
    {
        $this->assertSame(['action' => 'rewrite', 'path' => '/site'], $this->d(self::P, '/'));
        $this->assertSame(['action' => 'pass'], $this->d(self::P, '/site'));
        $this->assertSame(['action' => 'pass'], $this->d(self::P, '/site/pages/admission'));
        $this->assertSame(['action' => 'pass'], $this->d('CESPSY.example.test:443', '/site/formulaires/contact'));
        foreach (['/login', '/portal', '/site-admin', '/site-admin/pages', '/children', '/webhooks/whatsapp', '/siteX'] as $path) {
            $this->assertSame(['action' => 'redirect', 'host' => self::A], $this->d(self::P, $path), $path);
        }
    }

    public function testAppHostSendsPublicPagesToThePublicHostButKeepsAdmin(): void
    {
        $this->assertSame(['action' => 'redirect', 'host' => self::P], $this->d(self::A, '/site'));
        $this->assertSame(['action' => 'redirect', 'host' => self::P], $this->d(self::A, '/site/pages/test'));
        foreach (['/', '/login', '/site-admin', '/site-admin/pages', '/portal', '/webhooks/whatsapp'] as $path) {
            $this->assertSame(['action' => 'pass'], $this->d(self::A, $path), $path);
        }
    }

    public function testNoChangeWithoutConfigurationOrOnOtherHosts(): void
    {
        $this->assertSame(['action' => 'pass'], HostPolicy::decide(self::P, '/', '', ''));
        $this->assertSame(['action' => 'pass'], HostPolicy::decide(self::P, '/', self::P, ''));
        $this->assertSame(['action' => 'pass'], HostPolicy::decide(self::P, '/', self::P, self::P));
        $this->assertSame(['action' => 'pass'], $this->d('autre.example.test', '/'));
        $this->assertSame(['action' => 'pass'], $this->d('', '/login'));
    }
}
