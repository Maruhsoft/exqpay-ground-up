<?php
declare(strict_types=1);
namespace Exqpay\Security;
final class SessionCookiePolicy {
 public static function customer(bool $secure = true): array {
  return ['name'=>$secure?'__Host-exqpay_customer':'exqpay_customer','path'=>'/','domain'=>null,'secure'=>$secure,'httponly'=>true,'samesite'=>'Lax'];
 }
 public static function admin(bool $secure = true): array {
  return ['name'=>$secure?'__Host-exqpay_admin':'exqpay_admin','path'=>'/','domain'=>null,'secure'=>$secure,'httponly'=>true,'samesite'=>'Strict'];
 }
}
