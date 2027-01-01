# Exqpay v2 database initialization

This guide applies only to the isolated Exqpay v2 database. It must not be run against the legacy Exqpay production database.

## Environment

Configure the application environment from a secret manager or protected server environment. Set:

- `DB_PURPOSE=exqpay_v2` — mandatory safety assertion enforced by the PDO connection factory.
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
- `MFA_ENCRYPTION_KEY` — base64-encoded 32-byte libsodium secretbox key.
- `SESSION_SECURE_COOKIE=true` and `APP_ENV=production` in production.

Generate the MFA key once and store it securely:

```sh
php -r 'echo base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), PHP_EOL;'
```

Do not regenerate this key casually: existing MFA ciphertext depends on it. Key rotation requires a versioned re-encryption procedure.

## Initialize schema

Create a dedicated, empty MySQL 8 database and a least-privilege application user. Then apply the numbered SQL files in order:

1. `database/migrations/0001_identity_security_foundation.sql`
2. `database/migrations/0002_authentication_challenges.sql`
3. `database/seeds/0001_admin_roles_permissions.sql`

Example, after selecting the v2 database and credentials in your protected shell:

```sh
mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password "$DB_NAME" < database/migrations/0001_identity_security_foundation.sql
mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password "$DB_NAME" < database/migrations/0002_authentication_challenges.sql
mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password "$DB_NAME" < database/seeds/0001_admin_roles_permissions.sql
```

The migrations contain DDL and MySQL may implicitly commit DDL statements. Back up the empty v2 database before schema changes and inspect any partially applied migration before retrying it.

## Provision the first administrator

After schema and RBAC seed initialization, run from a trusted server terminal:

```sh
php bin/provision-admin.php <username> <email>
```

The command prompts for a password, creates the owner role assignment, enables mandatory TOTP MFA, and prints the authenticator secret and one-time recovery codes once. Store them securely. It does not create a default password or public HTTP setup route.

## Authentication endpoints

- `GET /api/v1/auth/customer/csrf` and `GET /api/v1/auth/admin/csrf`
- `POST /api/v1/auth/{customer|admin}/login`
- `POST /api/v1/auth/{customer|admin}/mfa/verify`
- `POST /api/v1/auth/{customer|admin}/logout`
- Customer MFA management: `POST /api/v1/auth/customer/mfa/enroll`, `/confirm`, `/disable`.

All POST endpoints require the corresponding CSRF cookie and `X-CSRF-Token` header. Session cookies are separate, HttpOnly, and host-only in secure deployments. Admin login always requires a configured TOTP factor or one-time recovery code.
