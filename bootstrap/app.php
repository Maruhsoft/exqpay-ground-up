<?php

declare(strict_types=1);

use Exqpay\Database\Connection;
use Exqpay\Http\Controller\AuthController;
use Exqpay\Http\Request;
use Exqpay\Http\Response;
use Exqpay\Http\Router;
use Exqpay\Security\Auth\AuthenticationService;
use Exqpay\Security\Mfa\MfaCipherFactory;
use Exqpay\Security\Mfa\MfaService;
use Exqpay\Security\SessionStore;

require dirname(__DIR__) . '/vendor/autoload.php';

$router = new Router();

$router->get('/api/v1/health', static function (Request $request): Response {
    return Response::success([
        'status' => 'ok',
        'service' => 'exqpay-v2',
        'api_version' => 'v1',
    ], 200, $request->requestId);
});

// Database and secret access remain lazy so health checks do not depend on the DB.
$authController = null;\n$customerOAuthController = null;\n$customerOAuth = static function () use (&$customerOAuthController): CustomerOAuthController {\n    if ($customerOAuthController instanceof CustomerOAuthController) return $customerOAuthController;\n    $db = Connection::fromEnvironment();\n    $cipher = MfaCipherFactory::fromEnvironment();\n    $sessions = new SessionStore($db, max(60, (int) (getenv('SESSION_IDLE_TIMEOUT') ?: 1800)));\n    $http = new NativeOAuthHttpClient();\n    $clientId = (string) (getenv('GOOGLE_OAUTH_CLIENT_ID') ?: '');\n    $clientSecret = (string) (getenv('GOOGLE_OAUTH_CLIENT_SECRET') ?: '');\n    $provider = new GoogleOidcProvider($http, new GoogleJwksIdTokenVerifier($http), $clientId, $clientSecret);\n    $service = new CustomerOAuthService($db, new OAuthProviderRegistry([$provider]), new PdoOAuthStateStore($db, $cipher), $sessions, max(300, (int) (getenv('SESSION_ABSOLUTE_TIMEOUT') ?: 43200)));\n    $customerOAuthController = new CustomerOAuthController($service, max(300, (int) (getenv('SESSION_ABSOLUTE_TIMEOUT') ?: 43200)));\n    return $customerOAuthController;\n};
$controller = static function () use (&$authController): AuthController {
    if ($authController instanceof AuthController) {
        return $authController;
    }

    $db = Connection::fromEnvironment();
    $sessionLifetime = max(300, (int) (getenv('SESSION_ABSOLUTE_TIMEOUT') ?: 43200));
    $idleTimeout = max(60, (int) (getenv('SESSION_IDLE_TIMEOUT') ?: 1800));
    $sessions = new SessionStore($db, $idleTimeout);
    $cipher = MfaCipherFactory::fromEnvironment();
    $authentication = new AuthenticationService($db, $sessions, $cipher, $sessionLifetime);
    $mfa = new MfaService($db, $cipher, (string) (getenv('MFA_ISSUER') ?: 'Exqpay'));
    $authController = new AuthController($authentication, $sessions, $mfa, $sessionLifetime);

    return $authController;
};

$router->get('/api/v1/auth/customer/google/start', static fn (Request $request): Response => $customerOAuth()->start($request));\n$router->get('/api/v1/auth/customer/google/callback', static fn (Request $request): Response => $customerOAuth()->callback($request));\n\nforeach (['customer', 'admin'] as $type) {
    $router->add('GET', "/api/v1/auth/{$type}/csrf", static fn (Request $request): Response => $controller()->csrf($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/login", static fn (Request $request): Response => $controller()->login($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/verify", static fn (Request $request): Response => $controller()->verifyMfa($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/logout", static fn (Request $request): Response => $controller()->logout($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/enroll", static fn (Request $request): Response => $controller()->beginMfaEnrollment($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/confirm", static fn (Request $request): Response => $controller()->confirmMfaEnrollment($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/disable", static fn (Request $request): Response => $controller()->disableMfa($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/recovery-codes/rotate", static fn (Request $request): Response => $controller()->rotateAdminRecoveryCodes($request, $type));
}

return static function (Request $request) use ($router): Response {
    try {
        return $router->dispatch($request);
    } catch (Throwable $exception) {
        error_log(sprintf(
            '[exqpay-v2] request_id=%s exception=%s message=%s',
            $request->requestId,
            $exception::class,
            $exception->getMessage()
        ));

        return Response::failure(
            'INTERNAL_ERROR',
            'The request could not be completed.',
            500,
            [],
            $request->requestId
        );
    }
};
