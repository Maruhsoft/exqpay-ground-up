<?php
declare(strict_types=1);

use Exqpay\Auth\Customer\OAuth\CustomerOAuthService;
use Exqpay\Auth\Customer\OAuth\GoogleJwksIdTokenVerifier;
use Exqpay\Auth\Customer\OAuth\GoogleOidcProvider;
use Exqpay\Auth\Customer\OAuth\NativeOAuthHttpClient;
use Exqpay\Auth\Customer\OAuth\OAuthProviderRegistry;
use Exqpay\Auth\Customer\OAuth\PdoOAuthStateStore;
use Exqpay\Config\Environment;
use Exqpay\Database\Connection;
use Exqpay\Http\Controller\AuthController;
use Exqpay\Http\Controller\CustomerOAuthController;
use Exqpay\Http\Request;
use Exqpay\Http\Response;
use Exqpay\Http\Router;
use Exqpay\Security\Auth\AuthenticationService;
use Exqpay\Security\Mfa\MfaCipherFactory;
use Exqpay\Security\Mfa\MfaService;
use Exqpay\Security\SessionStore;
use Exqpay\Security\StepUpGuard;

require dirname(__DIR__) . '/vendor/autoload.php';
Environment::load(dirname(__DIR__) . '/.env');

$router = new Router();
$router->get('/api/v1/health', static fn (Request $request): Response => Response::success([
    'status' => 'ok', 'service' => 'exqpay-v2', 'api_version' => 'v1',
], 200, $request->requestId));

$authController = null;
$customerOAuthController = null;\n$complianceController = null;\n\n$compliance = static function () use (&$complianceController): ComplianceController {\n    if ($complianceController instanceof ComplianceController) return $complianceController;\n    $db = Connection::fromEnvironment();\n    $cipher = MfaCipherFactory::fromEnvironment();\n    $sessions = new SessionStore($db, max(60, (int) (getenv('SESSION_IDLE_TIMEOUT') ?: 1800)));\n    $complianceController = new ComplianceController(\n        $sessions, new StepUpGuard($db, 300), new Permission(new PdoPermissionRepository($db)),\n        new KycWorkflow($db, new PrivateDocumentStorage(), $cipher), new PrivateDocumentStorage(),\n        new BankBeneficiaryWorkflow($db, $cipher),\n        new WithdrawalService($db, KycEligibility::fromEnvironment($db), new BankAccountWhitelist($db))\n    );\n    return $complianceController;\n};

$controller = static function () use (&$authController): AuthController {
    if ($authController instanceof AuthController) return $authController;
    $db = Connection::fromEnvironment();
    $sessionLifetime = max(300, (int) (getenv('SESSION_ABSOLUTE_TIMEOUT') ?: 43200));
    $sessions = new SessionStore($db, max(60, (int) (getenv('SESSION_IDLE_TIMEOUT') ?: 1800)));
    $cipher = MfaCipherFactory::fromEnvironment();
    $authController = new AuthController(
        new AuthenticationService($db, $sessions, $cipher, $sessionLifetime),
        $sessions,
        new MfaService($db, $cipher, (string) (getenv('MFA_ISSUER') ?: 'Exqpay')),
        $sessionLifetime
    );
    return $authController;
};

$customerOAuth = static function () use (&$customerOAuthController): CustomerOAuthController {
    if ($customerOAuthController instanceof CustomerOAuthController) return $customerOAuthController;
    $db = Connection::fromEnvironment();
    $http = new NativeOAuthHttpClient();
    $provider = new GoogleOidcProvider(
        $http,
        new GoogleJwksIdTokenVerifier($http),
        (string) (getenv('GOOGLE_OAUTH_CLIENT_ID') ?: ''),
        (string) (getenv('GOOGLE_OAUTH_CLIENT_SECRET') ?: '')
    );
    $lifetime = max(300, (int) (getenv('SESSION_ABSOLUTE_TIMEOUT') ?: 43200));
    $sessions = new SessionStore($db, max(60, (int) (getenv('SESSION_IDLE_TIMEOUT') ?: 1800)));
    $service = new CustomerOAuthService(
        $db,
        new OAuthProviderRegistry([$provider]),
        new PdoOAuthStateStore($db, MfaCipherFactory::fromEnvironment()),
        $sessions,
        $lifetime
    );
    $customerOAuthController = new CustomerOAuthController($service, $sessions, new StepUpGuard($db, 300), $lifetime);
    return $customerOAuthController;
};

\n$router->get('/api/v1/customer/kyc', static fn (Request $request): Response => $compliance()->customerKycStatus($request));
$router->add('POST', '/api/v1/customer/kyc/submissions', static fn (Request $request): Response => $compliance()->customerKycSubmit($request));
$router->get('/api/v1/admin/kyc/submissions', static fn (Request $request): Response => $compliance()->adminKycQueue($request));
$router->add('POST', '/api/v1/admin/kyc/review', static fn (Request $request): Response => $compliance()->adminKycReview($request));
$router->get('/api/v1/admin/kyc/document', static fn (Request $request): Response => $compliance()->adminKycDocument($request));
$router->get('/api/v1/customer/bank-accounts', static fn (Request $request): Response => $compliance()->customerBankAccounts($request));
$router->add('POST', '/api/v1/customer/bank-accounts', static fn (Request $request): Response => $compliance()->customerBankAdd($request));
$router->get('/api/v1/admin/bank-accounts', static fn (Request $request): Response => $compliance()->adminBankQueue($request));
$router->add('POST', '/api/v1/admin/bank-accounts/verify', static fn (Request $request): Response => $compliance()->adminBankVerify($request));
$router->add('POST', '/api/v1/admin/bank-accounts/whitelist', static fn (Request $request): Response => $compliance()->adminBankWhitelist($request));
$router->add('POST', '/api/v1/customer/withdrawals', static fn (Request $request): Response => $compliance()->customerWithdrawalRequest($request));
$router->get('/api/v1/customer/withdrawals', static fn (Request $request): Response => $compliance()->customerWithdrawalHistory($request));
$router->get('/api/v1/admin/withdrawals', static fn (Request $request): Response => $compliance()->adminWithdrawalQueue($request));
$router->add('POST', '/api/v1/admin/withdrawals/review', static fn (Request $request): Response => $compliance()->adminWithdrawalReview($request));
$router->add('POST', '/api/v1/admin/withdrawals/paid', static fn (Request $request): Response => $compliance()->adminWithdrawalPaid($request));
\n$router->get('/api/v1/auth/customer/google/start', static fn (Request $request): Response => $customerOAuth()->start($request));
$router->get('/api/v1/auth/customer/google/callback', static fn (Request $request): Response => $customerOAuth()->callback($request));
$router->add('POST', '/api/v1/auth/customer/google/link/start', static fn (Request $request): Response => $customerOAuth()->linkStart($request));
$router->get('/api/v1/auth/customer/google/link/callback', static fn (Request $request): Response => $customerOAuth()->linkCallback($request));

foreach (['customer', 'admin'] as $type) {
    $router->add('GET', "/api/v1/auth/{$type}/csrf", static fn (Request $request): Response => $controller()->csrf($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/login", static fn (Request $request): Response => $controller()->login($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/verify", static fn (Request $request): Response => $controller()->verifyMfa($request, $type));
    $router->add('POST', "/api/v1/auth/{$type}/mfa/step-up", static fn (Request $request): Response => $controller()->stepUp($request, $type));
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
        error_log(sprintf('[exqpay-v2] request_id=%s exception=%s message=%s', $request->requestId, $exception::class, $exception->getMessage()));
        return Response::failure('INTERNAL_ERROR', 'The request could not be completed.', 500, [], $request->requestId);
    }
};
