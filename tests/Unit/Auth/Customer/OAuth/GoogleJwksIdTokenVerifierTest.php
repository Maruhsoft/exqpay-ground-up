<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit\Auth\Customer\OAuth;

use Exqpay\Auth\Customer\OAuth\GoogleJwksIdTokenVerifier;
use Exqpay\Auth\Customer\OAuth\OAuthHttpClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GoogleJwksIdTokenVerifierTest extends TestCase
{
    public function testAcceptsValidGoogleStyleRs256TokenAndHashedNonce(): void
    {
        [$verifier,$token,$nonce] = $this->fixture();
        $claims = $verifier->verify($token,'client-id','https://accounts.google.com',hash('sha256',$nonce,true));
        self::assertSame('google-subject',$claims['sub']);
    }

    public function testRejectsNonceMismatch(): void
    {
        [$verifier,$token] = $this->fixture();
        $this->expectException(RuntimeException::class);
        $verifier->verify($token,'client-id','https://accounts.google.com',hash('sha256','different',true));
    }

    private function fixture(): array
    {
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $details=openssl_pkey_get_details($key);
        $nonce='nonce-value-for-test';
        $b64=static fn(string $v): string => rtrim(strtr(base64_encode($v),'+/','-_'),'=');
        $header=$b64(json_encode(['alg'=>'RS256','kid'=>'unit-key'],JSON_THROW_ON_ERROR));
        $claims=$b64(json_encode([
            'iss'=>'https://accounts.google.com','aud'=>'client-id','sub'=>'google-subject',
            'email'=>'customer@example.test','email_verified'=>true,'nonce'=>$nonce,
            'iat'=>time(),'exp'=>time()+300,
        ],JSON_THROW_ON_ERROR));
        $input=$header.'.'.$claims;
        openssl_sign($input,$signature,$key,OPENSSL_ALGO_SHA256);
        $token=$input.'.'.$b64($signature);
        $http=new class($details) implements OAuthHttpClient {
            public function __construct(private array $details) {}
            public function postForm(string $url,array $form,array $headers=[]): array { throw new RuntimeException('not used'); }
            public function getJson(string $url,array $headers=[]): array {
                $b64=static fn(string $v): string => rtrim(strtr(base64_encode($v),'+/','-_'),'=');
                return ['keys'=>[['kty'=>'RSA','use'=>'sig','alg'=>'RS256','kid'=>'unit-key','n'=>$b64($this->details['rsa']['n']),'e'=>$b64($this->details['rsa']['e'])]]];
            }
        };
        return [new GoogleJwksIdTokenVerifier($http),$token,$nonce];
    }
}
