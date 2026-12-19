<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Auth\Totp;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890" (RFC 6238)

    public function testRfc6238Vectors(): void
    {
        $this->assertSame('94287082', Totp::code(self::SECRET, 59, 8));
        $this->assertSame('07081804', Totp::code(self::SECRET, 1111111109, 8));
        $this->assertSame('89005924', Totp::code(self::SECRET, 1234567890, 8));
        $this->assertSame('287082', Totp::code(self::SECRET, 59, 6));
    }

    public function testVerifyAcceptsWindowAndReturnsStep(): void
    {
        $t = 1234567890;
        $code = Totp::code(self::SECRET, $t);
        $this->assertSame(intdiv($t, 30), Totp::verify(self::SECRET, $code, $t));
        $this->assertSame(intdiv($t, 30), Totp::verify(self::SECRET, $code, $t + 30)); // décalage d'un pas toléré
        $this->assertNull(Totp::verify(self::SECRET, $code, $t + 120));
    }

    public function testReplayIsRejected(): void
    {
        $t = 1234567890;
        $code = Totp::code(self::SECRET, $t);
        $step = Totp::verify(self::SECRET, $code, $t);
        $this->assertNotNull($step);
        $this->assertNull(Totp::verify(self::SECRET, $code, $t, 1, $step));
    }

    public function testRejectsMalformedCodes(): void
    {
        $this->assertNull(Totp::verify(self::SECRET, 'abcdef', 59));
        $this->assertNull(Totp::verify(self::SECRET, '12345', 59));
        $this->assertNull(Totp::verify(self::SECRET, '', 59));
    }

    public function testBase32RoundTrip(): void
    {
        $raw = random_bytes(20);
        $this->assertSame($raw, Totp::base32Decode(Totp::base32Encode($raw)));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::generateSecret());
    }
}
