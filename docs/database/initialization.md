# Exqpay v2 database initialization

This guide applies only to the isolated Exqpay v2 database. Never point it at the legacy Exqpay production database.

## Environment

Configure protected environment variables:

- `DB_PURPOSE=exqpay_v2` — mandatory safety assertion enforced by the PDO connection factory.
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
- `MFA_ENCRYPTION_KEY` — base64-encoded 32-byte libsodium secretbox key.
- `SESSION_SECURE_COOKIE=true` and `APP_ENV=production` in production.

Generate the MFA key once and store it securely:

```sh
php -r 'echo base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), PHP_EOL;'
```

Existing MFA ciphertext depends on this key. Do not regenerate it without a planned, versioned re-encryption procedure.

## Apply schema migrations

Provision a dedicated, empty MySQL 8 database and least-privilege migration credentials. Run:

```sh
php bin/migrate.php
```

The runner creates `schema_migrations`, acquires a MySQL advisory lock, applies numbered SQL files in lexical order, records SHA-256 checksums and refuses to run an applied migration whose contents have changed. Add a new numbered migration for every schema change; never edit a migration already applied to an environment.

MySQL DDL can implicitly commit. If a migration fails partway through, inspect the v2 schema and migration file before retrying; do not delete tracking rows or blindly rerun partially applied DDL. Back up the v2 database before schema changes.

Seed initial administrator roles and permissions after migrations:

```sh
mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" --password "$DB_NAME" < database/seeds/0001_admin_roles_permissions.sql
```

## One-time administrator provisioning

After schema and RBAC seed initialization, run from a trusted server terminal:

```sh
php bin/provision-admin.php <username> <email>
```

The command is intended for one-time initial owner creation. There is no public administrator signup or OAuth route. Admin login uses local credentials plus mandatory TOTP MFA. Keep the provisioner restricted to trusted operators and verify it refuses to create a second initial owner.

## Authentication direction

- Customer sign-in and registration use Google OAuth only at launch.
- Provider integrations must use a provider registry/adapter boundary so additional OAuth providers can be enabled later without changing customer journey logic. Apple OAuth is not enabled.
- Administrator authentication is separate: local credentials, mandatory MFA, no OAuth.
- Customer and administrator sessions/cookies remain separate.
