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
            $result = $this->oauth->begin('google',$redirect);
            $secure = getenv('SESSION_SECURE_COOKIE') === 'true' || getenv('APP_ENV') === 'production';
            $cookieName = ($secure ? '__Host-' : '') . 'exqpay_oauth_state';
            $cookie = $this->cookie($cookieName,$result['state'],['secure'=>$secure,'samesite'=>'Lax'],600,true);
            return Response::providerRedirect($result['authorization_url'],['Set-Cookie'=>$cookie]);
        } catch (RuntimeException) {
            return Response::failure('OAUTH_UNAVAILABLE','Google sign-in is temporarily unavailable.',503,[],$request->requestId);
        }
    }

    public function callback(Request $request): Response
    {
        $query = $request->query;
        $error = $query['error'] ?? null;
        $secure = getenv('SESSION_SECURE_COOKIE') === 'true' || getenv('APP_ENV') === 'production';
        $stateCookie = ($secure ? '__Host-' : '') . 'exqpay_oauth_state';
        $browserState = $this->cookieValue($request,$stateCookie);
        $clearState = $this->cookie($stateCookie,'',['secure'=>$secure,'samesite'=>'Lax'],0,true);
        if (is_string($error) && $error !== '') return Response::redirect('/auth/customer?oauth=cancelled',303,['Set-Cookie'=>$clearState]);
        $code = $query['code'] ?? null; $state = $query['state'] ?? null;
        if (!is_string($code) || !is_string($state) || $browserState === null || !hash_equals($browserState,$state)) return Response::redirect('/auth/customer?oauth=failed',303,['Set-Cookie'=>$clearState]);
        try {
            $result = $this->oauth->complete('google',$code,$state,$this->remoteAddress(),$request->header('user-agent'));
            $policy = SessionCookiePolicy::customer($secure);
            $csrf = CsrfToken::issue();
            $csrfPolicy=$policy; $csrfPolicy['httponly']=false;
            $cookies = [
                $clearState,
                $this->cookie($policy['name'],$result['token'],$policy,$this->sessionLifetimeSeconds,true),
                $this->cookie(($secure?'__Host-':'').'exqpay_csrf_customer',$csrf,$csrfPolicy,$this->sessionLifetimeSeconds,false),
            ];
            return Response::redirect('/customer?oauth=success',303,['Set-Cookie'=>$cookies]);
        } catch (RuntimeException) {
            return Response::redirect('/auth/customer?oauth=failed',303,['Set-Cookie'=>$clearState]);
        }
    }

    private function callbackUri(): string
    {
        $uri = getenv('GOOGLE_OAUTH_REDIRECT_URI');
        if (!is_string($uri) || $uri === '' || !str_starts_with($uri,'https://')) throw new RuntimeException('Google callback URL is not configured.');
        return $uri;
    }
    private function cookieValue(Request $request,string $name): ?string
    {
        foreach (explode(';',$request->header('cookie') ?? '') as $part) {
            $pair=explode('=',trim($part),2);
            if (count($pair)===2 && hash_equals($name,trim($pair[0]))) return rawurldecode(trim($pair[1]));
        }
        return null;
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
