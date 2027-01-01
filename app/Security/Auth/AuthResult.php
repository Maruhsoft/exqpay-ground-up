<?php
declare(strict_types=1);
namespace Exqpay\Security\Auth;

final readonly class AuthResult
{
    private function __construct(
        public string $status,
        public ?string $challengeToken = null,
        public ?string $sessionToken = null,
        public ?\DateTimeImmutable $expiresAt = null
    ) {}

    public static function authenticated(string $token, \DateTimeImmutable $expiresAt): self
    {
        return new self('authenticated', null, $token, $expiresAt);
    }

    public static function mfaRequired(string $challengeToken): self
    {
        return new self('mfa_required', $challengeToken);
    }
}
