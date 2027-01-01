<?php
declare(strict_types=1);
namespace Exqpay\Security;
final class SessionGuard {
 public function __construct(private SessionStore $sessions,private string $principalType) {
  if(!in_array($principalType,['customer','admin'],true))throw new \InvalidArgumentException('Invalid guard type.');
 }
 public function authenticate(?string $token):?Principal {
  if($token===null||$token==='')return null;
  return $this->sessions->resolve($this->principalType,$token);
 }
 public function revoke(?string $token):void {if($token!==null&&$token!=='')$this->sessions->revoke($this->principalType,$token);}
}
