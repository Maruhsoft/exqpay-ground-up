<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

interface OAuthProvider
{
    public function key(): string;

    /** @return array{authorization_url:string, state:string, code_verifier:string, nonce:string} */
    public function begin(string $redirectUri, array $scopes = ['openid', 'email', 'profile']): array;

    /** @return array{sub:string,email:string,email_verified:bool,name:string,nonce:string,issuer:string,audience:string} */
    public function verifyCallback(string $code, string $state, string $codeVerifier, string $expectedNonceHash, string $redirectUri): array;
}
