<?php
declare(strict_types=1);
namespace Exqpay\Http\Controller;

use Exqpay\Auth\Customer\OAuth\CustomerOAuthService;
use Exqpay\Http\Request;
use Exqpay\Http\Response;
use Exqpay\Security\CsrfToken;
use Exqpay\Security\SessionCookiePolicy;
use RuntimeException;

final class CustomerOAuthController
{
    public function __construct(private CustomerOAuthService $oauth, private int $sessionLifetimeSeconds = 43200) {}

    public function start(Request $request): Response
    {
        try {
            $redirect = $this->callbackUri();
            $url = $this->oauth->begin('google',$redirect);
            return Response::json(['success'=>true,'data'=>['provider'=>'google','authorization_url'=>$url],'meta'=>['request_id'=>$request->requestId]],200);
        } catch (RuntimeException) {
            return Response::failure('OAUTH_UNAVAILABLE','Google sign-in is temporarily unavailable.',503,[],$request->requestId);
        }
    }

    public function callback(Request $request): Response
    {
        $query = $request->query;
        $error = $query['error'] ?? null;
        if (is_string($error) && $error !== '') return Response::failure('OAUTH_CANCELLED','Google sign-in was cancelled or denied.',400,[],$request->requestId);
        $code = $query['code'] ?? null; $state = $query['state'] ?? null;
        if (!is_string($code) || !is_string($state)) return Response::failure('OAUTH_CALLBACK_INVALID','Google sign-in could not be completed.',400,[],$request->requestId);
        try {
            $result = $this->oauth->complete('google',$code,$state,$this->remoteAddress(),$request->header('user-agent'));
            $secure = getenv('SESSION_SECURE_COOKIE') === 'true' || getenv('APP_ENV') === 'production';
            $policy = SessionCookiePolicy::customer($secure);
            $csrf = CsrfToken::issue();
            $csrfPolicy=$policy; $csrfPolicy['httponly']=false;
            $cookies = [
                $this->cookie($policy['name'],$result['token'],$policy,$this->sessionLifetimeSeconds,true),
                $this->cookie(($secure?'__Host-':'').'exqpay_csrf_customer',$csrf,$csrfPolicy,$this->sessionLifetimeSeconds,false),
            ];
            return Response::json(['success'=>true,'data'=>['status'=>'authenticated','csrf_token'=>$csrf,'expires_at'=>$result['expires_at']->format(DATE_ATOM)],'meta'=>['request_id'=>$request->requestId]],200,['Set-Cookie'=>$cookies]);
        } catch (RuntimeException) {
            return Response::failure('OAUTH_AUTHENTICATION_FAILED','Google sign-in could not be completed. Please try again.',401,[],$request->requestId);
        }
    }

    private function callbackUri(): string
    {
        $uri = getenv('GOOGLE_OAUTH_REDIRECT_URI');
        if (!is_string($uri) || $uri === '' || !str_starts_with($uri,'https://')) throw new RuntimeException('Google callback URL is not configured.');
        return $uri;
    }
    private function remoteAddress(): ?string
    {
        $ip=$_SERVER['REMOTE_ADDR']??null;
        return is_string($ip)&&filter_var($ip,FILTER_VALIDATE_IP)?$ip:null;
    }
    private function cookie(string $name,string $value,array $policy,int $age,bool $httpOnly): string
    {
        $parts=[$name.'='.rawurlencode($value),'Path=/','Max-Age='.$age,'SameSite='.$policy['samesite']];
        if ($policy['secure']) $parts[]='Secure'; if ($httpOnly) $parts[]='HttpOnly';
        return implode('; ',$parts);
    }
}
