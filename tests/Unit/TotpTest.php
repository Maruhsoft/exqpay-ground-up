<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit;
use Exqpay\Security\Mfa\Totp;
use PHPUnit\Framework\TestCase;
final class TotpTest extends TestCase {
 public function testRfc6238Sha1SixDigitVectorAtUnixTime59():void {self::assertSame(287082,Totp::verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ','287082',59,0));}
 public function testRejectsInvalidAndReplayedCodes():void {
  $secret=Totp::generateSecret();$timestamp=1700000000;$step=intdiv($timestamp,30);
  $reflection=new \ReflectionClass(Totp::class);$method=$reflection->getMethod('code');$method->setAccessible(true);$code=$method->invoke(null,$secret,$step);
  self::assertNull(Totp::verify($secret,$code,$timestamp,0,$step));self::assertNull(Totp::verify($secret,'abc123',$timestamp));
 }
 public function testProvisioningUriContainsIssuerAndSecret():void {$uri=Totp::provisioningUri('JBSWY3DPEHPK3PXP','customer@example.com');self::assertStringStartsWith('otpauth://totp/',$uri);self::assertStringContainsString('issuer=Exqpay',$uri);}
}
