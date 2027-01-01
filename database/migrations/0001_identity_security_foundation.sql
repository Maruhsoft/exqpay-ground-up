-- Exqpay v2 identity/security foundation. MySQL 8.0+, InnoDB.
-- Additive only. Never run against the legacy production database.
CREATE TABLE customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE,
 email VARCHAR(254) NULL, email_normalized VARCHAR(254) NULL, display_name VARCHAR(120) NOT NULL,
 password_hash VARCHAR(255) NULL, status ENUM('pending','active','suspended','closed') NOT NULL DEFAULT 'pending',
 email_verified_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
 UNIQUE KEY uq_customer_email (email_normalized), KEY ix_customer_status_created(status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TABLE admins (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE,
 username VARCHAR(80) NOT NULL, email VARCHAR(254) NOT NULL, password_hash VARCHAR(255) NOT NULL,
 status ENUM('active','suspended','disabled') NOT NULL DEFAULT 'active', mfa_required TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
 UNIQUE KEY uq_admin_username(username), UNIQUE KEY uq_admin_email(email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE roles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(60) NOT NULL UNIQUE, label VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE permissions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(120) NOT NULL UNIQUE, description VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE admin_role_assignments (
 admin_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL, assigned_by BIGINT UNSIGNED NULL,
 assigned_at DATETIME(6) NOT NULL, PRIMARY KEY(admin_id,role_id),
 CONSTRAINT fk_ara_admin FOREIGN KEY(admin_id) REFERENCES admins(id),
 CONSTRAINT fk_ara_role FOREIGN KEY(role_id) REFERENCES roles(id),
 CONSTRAINT fk_ara_actor FOREIGN KEY(assigned_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE role_permissions (
 role_id BIGINT UNSIGNED NOT NULL, permission_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(role_id,permission_id),
 CONSTRAINT fk_rp_role FOREIGN KEY(role_id) REFERENCES roles(id),
 CONSTRAINT fk_rp_permission FOREIGN KEY(permission_id) REFERENCES permissions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Customer and admin sessions are intentionally separate tables and cookie scopes.
CREATE TABLE customer_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id BIGINT UNSIGNED NOT NULL,
 token_hash BINARY(32) NOT NULL UNIQUE, ip_address VARBINARY(16) NULL, user_agent_hash BINARY(32) NULL,
 mfa_verified_at DATETIME(6) NULL, last_seen_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL,
 revoked_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
 KEY ix_customer_session_owner(customer_id,revoked_at), KEY ix_customer_session_expiry(expires_at),
 CONSTRAINT fk_customer_session_owner FOREIGN KEY(customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE admin_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id BIGINT UNSIGNED NOT NULL,
 token_hash BINARY(32) NOT NULL UNIQUE, ip_address VARBINARY(16) NULL, user_agent_hash BINARY(32) NULL,
 mfa_verified_at DATETIME(6) NULL, last_seen_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL,
 revoked_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
 KEY ix_admin_session_owner(admin_id,revoked_at), KEY ix_admin_session_expiry(expires_at),
 CONSTRAINT fk_admin_session_owner FOREIGN KEY(admin_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mfa_methods (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, principal_type ENUM('customer','admin') NOT NULL,
 principal_id BIGINT UNSIGNED NOT NULL, method_type ENUM('totp') NOT NULL DEFAULT 'totp',
 secret_ciphertext VARBINARY(1024) NOT NULL, key_version SMALLINT UNSIGNED NOT NULL,
 state ENUM('pending','active','revoked') NOT NULL DEFAULT 'pending',
 confirmed_at DATETIME(6) NULL, last_used_step BIGINT NULL, failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, locked_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
 KEY ix_mfa_principal(principal_type,principal_id,state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mfa_recovery_codes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, mfa_method_id BIGINT UNSIGNED NOT NULL,
 code_hash VARCHAR(255) NOT NULL, used_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
 KEY ix_recovery_method(mfa_method_id,used_at),
 CONSTRAINT fk_recovery_mfa FOREIGN KEY(mfa_method_id) REFERENCES mfa_methods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE login_attempts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, principal_type ENUM('customer','admin') NOT NULL,
 identifier_hash BINARY(32) NOT NULL, ip_address VARBINARY(16) NULL, succeeded TINYINT(1) NOT NULL,
 attempted_at DATETIME(6) NOT NULL, KEY ix_login_throttle(principal_type,identifier_hash,attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE security_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, principal_type ENUM('customer','admin','system') NOT NULL,
 principal_id BIGINT UNSIGNED NULL, event_code VARCHAR(100) NOT NULL, correlation_id CHAR(36) NULL,
 metadata JSON NULL, ip_address VARBINARY(16) NULL, created_at DATETIME(6) NOT NULL,
 KEY ix_security_event_principal(principal_type,principal_id,created_at),
 KEY ix_security_event_code(event_code,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
