<?php
declare(strict_types=1);
namespace Exqpay\Auth\Customer\OAuth;

use Exqpay\Security\Principal;
use Exqpay\Security\SessionStore;
use Exqpay\Security\SessionToken;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

final class CustomerOAuthService
{
    public function __construct(
        private PDO $db,
        private OAuthProviderRegistry $providers,
        private OAuthStateStore $states,
        private SessionStore $sessions,
        private int $sessionLifetimeSeconds = 43200
    ) {
        if ($sessionLifetimeSeconds < 300) throw new \InvalidArgumentException('Invalid session lifetime.');
    }

    public function begin(string $providerKey, string $redirectUri): array
    {
        $provider = $this->providers->get($providerKey);
        $context = $provider->begin($redirectUri);
        $this->states->create($providerKey, $context['state'], $context['nonce'], $context['code_verifier'], $redirectUri);
        return ['authorization_url' => $context['authorization_url'], 'state' => $context['state']];
    }

    public function beginLink(string $providerKey, string $redirectUri, int $customerId): array
    {
        if ($customerId < 1) throw new RuntimeException('Authenticated customer is required.');
        $provider = $this->providers->get($providerKey);
        $context = $provider->begin($redirectUri);
        $this->states->create($providerKey, $context['state'], $context['nonce'], $context['code_verifier'], $redirectUri, 600, 'link', $customerId);
        return ['authorization_url' => $context['authorization_url'], 'state' => $context['state']];
    }

    /** Link a verified provider subject only to the customer bound to the one-time state. */
    public function completeLink(string $providerKey, string $code, string $state, int $authenticatedCustomerId): void
    {
        if ($authenticatedCustomerId < 1 || $code === '' || strlen($code) > 4096 || $state === '' || strlen($state) > 256) {
            throw new RuntimeException('Invalid account-linking callback.');
        }
        $context = $this->states->consume($providerKey, $state);
        if ($context === null || ($context['purpose'] ?? null) !== 'link'
            || ($context['customer_id'] ?? null) !== $authenticatedCustomerId
            || !is_string($context['nonce_hash'] ?? null) || strlen($context['nonce_hash']) !== 32
            || !is_string($context['code_verifier'] ?? null) || !is_string($context['redirect_uri'] ?? null)) {
            throw new RuntimeException('Account-linking state is invalid, expired, or belongs to another customer.');
        }
        $claims = $this->providers->get($providerKey)->verifyCallback($code, $state, $context['code_verifier'], $context['nonce_hash'], $context['redirect_uri']);
        $subject = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255 || !is_string($email)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false || ($claims['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Verified Google identity claims are required.');
        }

        $this->db->beginTransaction();
        try {
            $customer = $this->db->prepare("SELECT id FROM customers WHERE id=:id AND status='active' LIMIT 1 FOR UPDATE");
            $customer->execute(['id' => $authenticatedCustomerId]);
            if ($customer->fetchColumn() === false) throw new RuntimeException('Customer account is not active.');

            $existing = $this->db->prepare('SELECT customer_id FROM customer_oauth_identities WHERE provider=:provider AND provider_subject=:subject LIMIT 1 FOR UPDATE');
            $existing->execute(['provider' => $providerKey, 'subject' => $subject]);
            $owner = $existing->fetchColumn();
            if ($owner !== false && (int) $owner !== $authenticatedCustomerId) {
                throw new RuntimeException('This Google account is already linked to another Exqpay account.');
            }
            if ($owner === false) {
                $providerForCustomer = $this->db->prepare('SELECT id FROM customer_oauth_identities WHERE customer_id=:customer AND provider=:provider LIMIT 1 FOR UPDATE');
                $providerForCustomer->execute(['customer' => $authenticatedCustomerId, 'provider' => $providerKey]);
                if ($providerForCustomer->fetchColumn() !== false) throw new RuntimeException('A Google account is already linked to this Exqpay account.');
                $link = $this->db->prepare('INSERT INTO customer_oauth_identities (customer_id,provider,provider_subject,provider_email,email_verified,created_at,last_login_at) VALUES (:customer,:provider,:subject,:email,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))');
                $link->execute(['customer' => $authenticatedCustomerId, 'provider' => $providerKey, 'subject' => $subject, 'email' => strtolower(trim($email))]);
            }
            $event = $this->db->prepare("INSERT INTO security_events (principal_type,principal_id,event_code,metadata,created_at) VALUES ('customer',:id,'customer.oauth.google_linked',JSON_OBJECT('provider','google'),UTC_TIMESTAMP(6))");
            $event->execute(['id' => $authenticatedCustomerId]);
            $this->db->commit();
        } catch (\\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** @return array{token:string,expires_at:DateTimeImmutable,customer_id:int} */
    public function complete(string $providerKey, string $code, string $state, ?string $ip, ?string $userAgent): array
    {
        if ($code === '' || strlen($code) > 4096 || $state === '' || strlen($state) > 256) throw new RuntimeException('Invalid OAuth callback.');
        $context = $this->states->consume($providerKey, $state);
        if ($context === null || ($context['purpose'] ?? 'login') !== 'login' || !is_string($context['nonce_hash'] ?? null) || strlen($context['nonce_hash']) !== 32
            || !is_string($context['code_verifier'] ?? null) || !is_string($context['redirect_uri'] ?? null)) {
            throw new RuntimeException('OAuth state is invalid, expired or already used.');
        }
        $claims = $this->providers->get($providerKey)->verifyCallback($code, $state, $context['code_verifier'], $context['nonce_hash'], $context['redirect_uri']);
        $subject = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255 || !is_string($email)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false || ($claims['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Verified customer identity claims are required.');
        }
        $normalizedEmail = strtolower(trim($email));
        $name = is_string($claims['name'] ?? null) ? trim($claims['name']) : '';
        if ($name === '') $name = strstr($normalizedEmail, '@', true) ?: 'Exqpay customer';
        $name = function_exists('mb_substr') ? mb_substr($name, 0, 120) : substr($name, 0, 120);

        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare('SELECT i.customer_id,c.status FROM customer_oauth_identities i INNER JOIN customers c ON c.id=i.customer_id WHERE i.provider=:provider AND i.provider_subject=:subject LIMIT 1 FOR UPDATE');
            $find->execute(['provider'=>$providerKey,'subject'=>$subject]);
            $identity = $find->fetch(PDO::FETCH_ASSOC);
            if ($identity) {
                if ($identity['status'] !== 'active') throw new RuntimeException('Customer account is not active.');
                $customerId = (int)$identity['customer_id'];
                $update = $this->db->prepare('UPDATE customer_oauth_identities SET provider_email=:email,email_verified=1,last_login_at=UTC_TIMESTAMP(6) WHERE provider=:provider AND provider_subject=:subject');
                $update->execute(['email'=>$normalizedEmail,'provider'=>$providerKey,'subject'=>$subject]);
            } else {
                // Email equality is deliberately not an account-linking mechanism.
                $collision = $this->db->prepare('SELECT id FROM customers WHERE email_normalized=:email LIMIT 1');
                $collision->execute(['email'=>$normalizedEmail]);
                if ($collision->fetchColumn() !== false) throw new RuntimeException('An account with this email already exists. Sign in to that account and link Google from its security settings.');
                $create = $this->db->prepare("INSERT INTO customers (public_id,email,email_normalized,display_name,password_hash,status,email_verified_at,created_at,updated_at) VALUES (:public,:email,:normalized,:name,NULL,'active',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))");
                $create->execute(['public'=>$this->publicId(),'email'=>$email,'normalized'=>$normalizedEmail,'name'=>$name]);
                $customerId = (int)$this->db->lastInsertId();
                $link = $this->db->prepare('INSERT INTO customer_oauth_identities (customer_id,provider,provider_subject,provider_email,email_verified,created_at,last_login_at) VALUES (:customer,:provider,:subject,:email,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))');
                $link->execute(['customer'=>$customerId,'provider'=>$providerKey,'subject'=>$subject,'email'=>$normalizedEmail]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }

        $token = SessionToken::issue();
        $expires = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+' . $this->sessionLifetimeSeconds . ' seconds');
        $this->sessions->create(new Principal('customer',$customerId),$token,$expires,$ip,$userAgent,null);
        return ['token'=>$token,'expires_at'=>$expires,'customer_id'=>$customerId];
    }

    private function publicId(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $bytes = random_bytes(16);
        $bits = '00';
        foreach (str_split($bytes) as $byte) $bits .= str_pad(decbin(ord($byte)),8,'0',STR_PAD_LEFT);
        $out = '';
        for ($i=0;$i<26;$i++) {
            $value = bindec(substr($bits,$i*5,5));
            $out .= $alphabet[$value];
        }
        return $out;
    }
}
