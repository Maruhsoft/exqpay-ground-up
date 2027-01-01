<?php
declare(strict_types=1);
namespace Exqpay\Http\Controller;

use Exqpay\Http\Request;
use Exqpay\Http\Response;
use Exqpay\Security\Auth\AuthenticationService;
use Exqpay\Security\Auth\AuthResult;
use Exqpay\Security\CsrfToken;
use Exqpay\Security\Mfa\MfaService;
use Exqpay\Security\Principal;
use Exqpay\Security\SessionCookiePolicy;
use Exqpay\Security\SessionStore;
use RuntimeException;

final class AuthController
{
    public function __construct(
        private AuthenticationService $authentication,
        private SessionStore $sessions,
        private MfaService $mfa,
        private int $sessionLifetimeSeconds = 43200
    ) {}

    public function csrf(Request $request, string $type): Response
    {
        if (!$this->validType($type)) return $this->notFound($request);
        $token = CsrfToken::issue();
        $policy = SessionCookiePolicy::$type($this->secureCookies());
        $cookieName = $this->csrfCookieName($type);
        return Response::json([
            'success' => true,
            'data' => ['csrf_token' => $token],
            'meta' => ['request_id' => $request->requestId],
        ], 200, ['Set-Cookie' => $this->cookie($cookieName, $token, $policy, $this->sessionLifetimeSeconds, false)]);
    }

    public function login(Request $request, string $type): Response
    {
        if (!$this->validType($type)) return $this->notFound($request);
        if ($type === 'customer') return Response::failure('OAUTH_REQUIRED', 'Customer sign-in uses Google. Continue with Google to access your account.', 405, [], $request->requestId);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $body = $request->json();
        if ($body === null) return Response::failure('INVALID_JSON', 'A valid JSON body is required.', 400, [], $request->requestId);

        try {
            $result = $this->authentication->login(
                $type,
                is_string($body['identifier'] ?? null) ? $body['identifier'] : '',
                is_string($body['password'] ?? null) ? $body['password'] : '',
                $this->remoteAddress(),
                $request->header('user-agent')
            );
            if ($result->status === 'mfa_required') {
                return Response::json([
                    'success' => true,
                    'data' => ['status' => 'mfa_required', 'challenge_token' => $result->challengeToken],
                    'meta' => ['request_id' => $request->requestId],
                ], 202);
            }
            return $this->authenticatedResponse($request, $type, $result);
        } catch (RuntimeException $error) {
            $throttled = str_contains(strtolower($error->getMessage()), 'too many login attempts');
            return Response::failure(
                $throttled ? 'RATE_LIMITED' : 'AUTHENTICATION_FAILED',
                $throttled ? 'Too many attempts. Try again later.' : 'The supplied credentials could not be verified.',
                $throttled ? 429 : 401,
                [],
                $request->requestId,
                $throttled ? ['Retry-After' => '900'] : []
            );
        }
    }

    public function verifyMfa(Request $request, string $type): Response
    {
        if (!$this->validType($type)) return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $body = $request->json();
        if ($body === null) return Response::failure('INVALID_JSON', 'A valid JSON body is required.', 400, [], $request->requestId);

        try {
            $result = $this->authentication->completeMfaLogin(
                $type,
                is_string($body['challenge_token'] ?? null) ? $body['challenge_token'] : '',
                is_string($body['code'] ?? null) ? $body['code'] : '',
                $this->remoteAddress(),
                $request->header('user-agent')
            );
            return $this->authenticatedResponse($request, $type, $result);
        } catch (RuntimeException) {
            return Response::failure('MFA_VERIFICATION_FAILED', 'The verification could not be completed.', 401, [], $request->requestId);
        }
    }

    public function stepUp(Request $request, string $type): Response
    {
        if (!$this->validType($type)) return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $principal = $this->authenticatedPrincipal($request, $type);
        if ($principal === null) return Response::failure('UNAUTHENTICATED', 'Authentication is required.', 401, [], $request->requestId);
        $token = $this->cookieValue($request, SessionCookiePolicy::$type($this->secureCookies())['name']);
        $body = $request->json();
        if ($body === null || !is_string($body['code'] ?? null)) {
            return Response::failure('INVALID_INPUT', 'A valid authenticator code is required.', 422, [], $request->requestId);
        }
        try {
            $this->mfa->verifyStepUp($principal, $body['code']);
            if ($token === null || !$this->sessions->markMfaVerified($type, $token, new \\DateTimeImmutable('now', new \\DateTimeZone('UTC')))) {
                return Response::failure('SESSION_EXPIRED', 'The session is no longer active.', 401, [], $request->requestId);
            }
            return Response::success(['status'=>'mfa_verified','valid_for_seconds'=>300], 200, $request->requestId);
        } catch (RuntimeException) {
            return Response::failure('MFA_VERIFICATION_FAILED', 'A fresh authenticator code could not be verified.', 403, [], $request->requestId);
        }
    }

    public function logout(Request $request, string $type): Response
    {
        if (!$this->validType($type)) return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);

        $policy = SessionCookiePolicy::$type($this->secureCookies());
        $token = $this->cookieValue($request, $policy['name']);
        if ($token !== null) $this->sessions->revoke($type, $token);

        $clear = $this->cookie($policy['name'], '', $policy, 0, true);
        $csrfPolicy = $policy;
        $csrfPolicy['httponly'] = false;
        $clearCsrf = $this->cookie($this->csrfCookieName($type), '', $csrfPolicy, 0, false);
        return Response::json([
            'success' => true,
            'data' => ['status' => 'signed_out'],
            'meta' => ['request_id' => $request->requestId],
        ], 200, ['Set-Cookie' => [$clear, $clearCsrf]]);
    }

    private function authenticatedResponse(Request $request, string $type, AuthResult $result): Response
    {
        if ($result->sessionToken === null || $result->expiresAt === null) {
            return Response::failure('AUTHENTICATION_FAILED', 'The session could not be created.', 500, [], $request->requestId);
        }
        $policy = SessionCookiePolicy::$type($this->secureCookies());
        $csrf = CsrfToken::issue();
        $csrfPolicy = $policy;
        $csrfPolicy['httponly'] = false;
        return Response::json([
            'success' => true,
            'data' => ['status' => 'authenticated', 'csrf_token' => $csrf, 'expires_at' => $result->expiresAt->format(DATE_ATOM)],
            'meta' => ['request_id' => $request->requestId],
        ], 200, [
            'Set-Cookie' => [
                $this->cookie($policy['name'], $result->sessionToken, $policy, $this->sessionLifetimeSeconds, true),
                $this->cookie($this->csrfCookieName($type), $csrf, $csrfPolicy, $this->sessionLifetimeSeconds, false),
            ],
        ]);
    }

    public function rotateAdminRecoveryCodes(Request $request, string $type): Response
    {
        if ($type !== 'admin') return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $principal = $this->authenticatedPrincipal($request, $type);
        if ($principal === null) return Response::failure('UNAUTHENTICATED', 'Authentication is required.', 401, [], $request->requestId);
        $body = $request->json() ?? [];
        $code = is_string($body['code'] ?? null) ? $body['code'] : '';
        try {
            $codes = $this->mfa->rotateAdminRecoveryCodes($principal, $code);
            return Response::json(['success' => true, 'data' => ['status' => 'rotated', 'recovery_codes' => $codes, 'display_once' => true], 'meta' => ['request_id' => $request->requestId]], 200);
        } catch (RuntimeException) {
            return Response::failure('RECOVERY_CODE_ROTATION_FAILED', 'Recovery codes could not be rotated. Verify your current authenticator code.', 403, [], $request->requestId);
        }
    }
    public function beginMfaEnrollment(Request $request, string $type): Response
    {
        if ($type !== 'customer') return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $principal = $this->authenticatedPrincipal($request, $type);
        if ($principal === null) return Response::failure('UNAUTHENTICATED', 'Authentication is required.', 401, [], $request->requestId);
        $body = $request->json() ?? [];
        $label = is_string($body['account_label'] ?? null) && trim($body['account_label']) !== ''
            ? trim($body['account_label'])
            : 'Exqpay customer ' . $principal->id;
        try {
            return Response::json([
                'success' => true,
                'data' => $this->mfa->beginEnrollment($principal, $label),
                'meta' => ['request_id' => $request->requestId],
            ], 200);
        } catch (RuntimeException) {
            return Response::failure('MFA_ENROLLMENT_UNAVAILABLE', 'MFA enrollment could not be started.', 409, [], $request->requestId);
        }
    }

    public function confirmMfaEnrollment(Request $request, string $type): Response
    {
        if ($type !== 'customer') return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $principal = $this->authenticatedPrincipal($request, $type);
        if ($principal === null) return Response::failure('UNAUTHENTICATED', 'Authentication is required.', 401, [], $request->requestId);
        $body = $request->json() ?? [];
        $code = is_string($body['code'] ?? null) ? $body['code'] : '';
        try {
            $codes = $this->mfa->confirmEnrollment($principal, $code);
            return Response::json([
                'success' => true,
                'data' => ['status' => 'enabled', 'recovery_codes' => $codes],
                'meta' => ['request_id' => $request->requestId],
            ], 200);
        } catch (RuntimeException) {
            return Response::failure('MFA_CONFIRMATION_FAILED', 'The authenticator code could not be verified.', 422, [], $request->requestId);
        }
    }

    public function disableMfa(Request $request, string $type): Response
    {
        if ($type !== 'customer') return $this->notFound($request);
        if (!$this->csrfValid($request, $type)) return $this->csrfFailure($request);
        $principal = $this->authenticatedPrincipal($request, $type);
        if ($principal === null) return Response::failure('UNAUTHENTICATED', 'Authentication is required.', 401, [], $request->requestId);
        $body = $request->json() ?? [];
        $code = is_string($body['code'] ?? null) ? $body['code'] : '';
        try {
            $this->mfa->disable($principal, $code);
            $policy = SessionCookiePolicy::customer($this->secureCookies());
            return Response::json([
                'success' => true,
                'data' => ['status' => 'disabled', 'reauthentication_required' => true],
                'meta' => ['request_id' => $request->requestId],
            ], 200, ['Set-Cookie' => $this->cookie($policy['name'], '', $policy, 0, true)]);
        } catch (RuntimeException) {
            return Response::failure('MFA_DISABLE_FAILED', 'MFA could not be disabled. Verify your current authenticator code.', 403, [], $request->requestId);
        }
    }

    private function authenticatedPrincipal(Request $request, string $type): ?Principal
    {
        $policy = SessionCookiePolicy::$type($this->secureCookies());
        $token = $this->cookieValue($request, $policy['name']);
        return $token === null ? null : $this->sessions->resolve($type, $token);
    }

    private function csrfValid(Request $request, string $type): bool
    {
        return CsrfToken::matches($this->cookieValue($request, $this->csrfCookieName($type)), $request->header('x-csrf-token'));
    }

    private function cookieValue(Request $request, string $name): ?string
    {
        $header = $request->header('cookie') ?? '';
        foreach (explode(';', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) === 2 && hash_equals($name, trim($pair[0]))) {
                return rawurldecode(trim($pair[1]));
            }
        }
        return null;
    }

    private function cookie(string $name, string $value, array $policy, int $maxAge, bool $httpOnly): string
    {
        $parts = [$name . '=' . rawurlencode($value), 'Path=/', 'Max-Age=' . $maxAge, 'SameSite=' . $policy['samesite']];
        if ($policy['secure']) $parts[] = 'Secure';
        if ($httpOnly) $parts[] = 'HttpOnly';
        return implode('; ', $parts);
    }

    private function csrfCookieName(string $type): string
    {
        return ($this->secureCookies() ? '__Host-' : '') . 'exqpay_csrf_' . $type;
    }

    private function secureCookies(): bool
    {
        return getenv('SESSION_SECURE_COOKIE') === 'true' || getenv('APP_ENV') === 'production';
    }

    private function remoteAddress(): ?string
    {
        $address = $_SERVER['REMOTE_ADDR'] ?? null;
        return is_string($address) && filter_var($address, FILTER_VALIDATE_IP) ? $address : null;
    }

    private function validType(string $type): bool
    {
        return in_array($type, ['customer', 'admin'], true);
    }

    private function notFound(Request $request): Response
    {
        return Response::failure('NOT_FOUND', 'The requested resource was not found.', 404, [], $request->requestId);
    }

    private function csrfFailure(Request $request): Response
    {
        return Response::failure('CSRF_FAILED', 'The request could not be verified.', 403, [], $request->requestId);
    }
}
