<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

interface IdTokenVerifier
{
    /** @return array{sub:string,email:string,email_verified:bool,name:string,nonce:string,issuer:string,audience:string} */
    public function verify(string $idToken, string $expectedAudience, string $expectedIssuer, string $expectedNonceHash): array;
}
