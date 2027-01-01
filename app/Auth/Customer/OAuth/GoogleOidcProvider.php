<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

use RuntimeException;

final class GoogleOidcProvider implements OAuthProvider
{
    private const AUTHORIZATION_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const ISSUER = 'https://accounts.google.com';

    public function __construct(
        private OAuthHttpClient $http,
        private IdTokenVerifier $tokens,
        private string $clientId,
        private string $clientSecret
    ) {
        if (trim($clientId) === '' || trim($clientSecret) === '') {
            throw new RuntimeException('Google customer OAuth credentials are not configured.');
        }
    }

    public function key(): string
    {
        return 'google';
    }

    public function begin(string $redirectUri, array $scopes = ['openid', 'email', 'profile']): array
    {
        $this->assertRedirectUri($redirectUri);
        $scopes = array_values(array_unique($scopes));
        sort($scopes);
        if ($scopes !== ['email', 'openid', 'profile']) {
            throw new RuntimeException('Google OAuth scopes must be limited to openid, email and profile.');
        }
        $state = self::randomToken(32);
        $nonce = self::randomToken(32);
        $verifier = self::randomToken(48);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $url = self::AUTHORIZATION_ENDPOINT . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return ['authorization_url' => $url, 'state' => $state, 'code_verifier' => $verifier, 'nonce' => $nonce];
    }

    public function verifyCallback(string $code, string $state, string $codeVerifier, string $expectedNonceHash, string $redirectUri): array
    {
        if ($code === '' || strlen($code) > 4096 || $state === '' || $codeVerifier === '' || strlen($expectedNonceHash) !== 32) {
            throw new RuntimeException('Invalid Google OAuth callback.');
        }
        $this->assertRedirectUri($redirectUri);
        $tokens = $this->http->postForm(self::TOKEN_ENDPOINT, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ], ['Accept' => 'application/json']);

        $idToken = $tokens['id_token'] ?? null;
        if (!is_string($idToken) || $idToken === '') {
            throw new RuntimeException('Google did not return an OpenID Connect ID token.');
        }
        $claims = $this->tokens->verify($idToken, $this->clientId, self::ISSUER, $expectedNonceHash);
        if (($claims['email_verified'] ?? false) !== true || trim((string) ($claims['sub'] ?? '')) === '') {
            throw new RuntimeException('Google customer identity is not verified.');
        }
        return $claims;
    }

    private function assertRedirectUri(string $redirectUri): void
    {
        $parts = parse_url($redirectUri);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || $parts['scheme'] !== 'https') {
            throw new RuntimeException('Google OAuth redirect URI must be an HTTPS URL.');
        }
    }

    private static function randomToken(int $bytes): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
