<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Crypto;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CryptoTest extends TestCase
{
    private function key(): string
    {
        return random_bytes(32);
    }

    public function testRoundTripAndNonDeterministic(): void
    {
        $c = new Crypto(['1' => $this->key()], '1');
        $a = $c->encrypt('donnée fictive', 'test');
        $b = $c->encrypt('donnée fictive', 'test');
        $this->assertNotSame($a, $b);
        $this->assertStringStartsWith('v1:', $a);
        $this->assertSame('donnée fictive', $c->decrypt($a, 'test'));
    }

    public function testTamperingIsDetected(): void
    {
        $c = new Crypto(['1' => $this->key()], '1');
        $p = $c->encrypt('x', 'test');
        $raw = base64_decode(substr($p, 3));
        $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] ^ "\x01";
        $this->expectException(RuntimeException::class);
        $c->decrypt('v1:' . base64_encode($raw), 'test');
    }

    public function testPurposeSeparation(): void
    {
        $c = new Crypto(['1' => $this->key()], '1');
        $p = $c->encrypt('secret', 'mfa');
        $this->expectException(RuntimeException::class);
        $c->decrypt($p, 'medical');
    }

    public function testKeyRotation(): void
    {
        $k1 = $this->key();
        $old = (new Crypto(['1' => $k1], '1'))->encrypt('ancien', 'p');
        $new = new Crypto(['1' => $k1, '2' => $this->key()], '2');
        $this->assertSame('ancien', $new->decrypt($old, 'p'));
        $this->assertTrue($new->needsRotation($old));
        $this->assertFalse($new->needsRotation($new->encrypt('x', 'p')));
    }

    public function testWrongKeyFails(): void
    {
        $p = (new Crypto(['1' => $this->key()], '1'))->encrypt('x', 'p');
        $this->expectException(RuntimeException::class);
        (new Crypto(['1' => $this->key()], '1'))->decrypt($p, 'p');
    }

    public function testInvalidKeyLengthRejected(): void
    {
        $this->expectException(RuntimeException::class);
        new Crypto(['1' => 'trop-court'], '1');
    }
}
