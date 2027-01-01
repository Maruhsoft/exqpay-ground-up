<?php
declare(strict_types=1);
namespace Exqpay\Auth\Customer\OAuth;
use RuntimeException;
final class GoogleJwksIdTokenVerifier implements IdTokenVerifier
{
    private const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    private static array $cache = [];
    public function __construct(private OAuthHttpClient $http, private int $clockSkewSeconds = 60) {
        if ($clockSkewSeconds < 0 || $clockSkewSeconds > 120) throw new \InvalidArgumentException('Invalid OIDC clock skew.');
    }
    public function verify(string $idToken, string $audience, string $issuer, string $expectedNonce): array
    {
        if (strlen($idToken) > 16384) throw new RuntimeException('Invalid OpenID Connect token size.');
        $parts = explode('.', $idToken); if (count($parts) !== 3) throw new RuntimeException('Malformed OpenID Connect token.');
        $header = $this->jsonPart($parts[0]); $claims = $this->jsonPart($parts[1]);
        if (($header['alg'] ?? null) !== 'RS256' || !is_string($header['kid'] ?? null) || $header['kid'] === '') throw new RuntimeException('Unsupported OpenID Connect signing algorithm.');
        $signature = $this->b64($parts[2]);
        if (openssl_verify($parts[0] . '.' . $parts[1], $signature, $this->key($header['kid']), OPENSSL_ALGO_SHA256) !== 1) throw new RuntimeException('Invalid OpenID Connect signature.');
        $now = time(); $exp = $claims['exp'] ?? null; $iat = $claims['iat'] ?? null;
        if (($claims['iss'] ?? null) !== $issuer || !$this->audience($claims, $audience)
            || !is_int($exp) || !is_int($iat) || $exp < $now - $this->clockSkewSeconds || $iat > $now + $this->clockSkewSeconds || $exp <= $iat
            || !is_string($claims['sub'] ?? null) || $claims['sub'] === ''
            || !is_string($claims['nonce'] ?? null) || !hash_equals($expectedNonce, hash('sha256', $claims['nonce'], true))) throw new RuntimeException('OpenID Connect token claims failed validation.');
        if (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + $this->clockSkewSeconds)) throw new RuntimeException('OpenID Connect token is not yet valid.');
        return $claims;
    }
    private function key(string $kid): string
    {
        $now = time(); if (isset(self::$cache[$kid]) && self::$cache[$kid]['until'] > $now) return self::$cache[$kid]['pem'];
        $set = $this->http->getJson(self::JWKS_URL, ['Accept'=>'application/json'])['keys'] ?? null;
        if (!is_array($set)) throw new RuntimeException('Google signing keys are unavailable.');
        foreach ($set as $jwk) {
            if (!is_array($jwk) || ($jwk['kty'] ?? null) !== 'RSA' || ($jwk['use'] ?? 'sig') !== 'sig' || ($jwk['alg'] ?? 'RS256') !== 'RS256'
                || !is_string($jwk['kid'] ?? null) || !is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) continue;
            self::$cache[$jwk['kid']] = ['pem'=>$this->pem($jwk['n'], $jwk['e']), 'until'=>$now + 300];
        }
        if (!isset(self::$cache[$kid])) throw new RuntimeException('Unknown Google signing key.');
        return self::$cache[$kid]['pem'];
    }
    private function pem(string $n, string $e): string
    {
        $integer = fn(string $v): string => "\x02" . $this->len(strlen($v) + ((ord($v[0]) & 128) ? 1 : 0)) . (((ord($v[0]) & 128) ? "\x00" : '') . $v);
        $rsa = "\x30" . $this->len(strlen($integer($this->b64($n)) . $integer($this->b64($e)))) . $integer($this->b64($n)) . $integer($this->b64($e));
        $alg = hex2bin('300d06092a864886f70d0101010500');
        $bits = "\x03" . $this->len(strlen($rsa)+1) . "\x00" . $rsa;
        $spki = "\x30" . $this->len(strlen($alg.$bits)) . $alg . $bits;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }
    private function len(int $n): string {
        if ($n < 128) return chr($n); $s=''; while ($n>0) { $s=chr($n&255).$s; $n >>= 8; } return chr(128|strlen($s)).$s;
    }
    private function audience(array $claims, string $audience): bool
    {
        $aud = $claims['aud'] ?? null;
        if (is_string($aud)) return hash_equals($audience, $aud);
        if (!is_array($aud) || !in_array($audience, $aud, true)) return false;
        if (count($aud) > 1 && !isset($claims['azp'])) return false;
        return !isset($claims['azp']) || (is_string($claims['azp']) && hash_equals($audience, $claims['azp']));
    }

    private function jsonPart(string $v): array {
        try { $r=json_decode($this->b64($v),true,32,JSON_THROW_ON_ERROR); } catch (\Throwable) { throw new RuntimeException('Malformed OpenID Connect token.'); }
        if (!is_array($r)) throw new RuntimeException('Malformed OpenID Connect token.'); return $r;
    }
    private function b64(string $v): string {
        if ($v==='' || !preg_match('/^[A-Za-z0-9_-]+$/D',$v)) throw new RuntimeException('Malformed base64url value.');
        $r=base64_decode(strtr($v,'-_','+/').str_repeat('=',(4-strlen($v)%4)%4),true);
        if ($r===false) throw new RuntimeException('Malformed base64url value.'); return $r;
    }
}
