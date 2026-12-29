# LANGuard Enterprise

Network Security and Management Platform.

Initial application foundation for LANGuard Enterprise. The backend targets native PHP 8.3+ and uses no application framework.

## HTTP entry point

Configure the web server document root as `public/` and route requests through `public/index.php`.

- `GET /health/live` reports that the PHP process can serve requests.
- `GET /health/ready` probes configured PostgreSQL and Redis dependencies. It returns HTTP 503 when either dependency is missing, misconfigured, or unavailable.

Readiness configuration uses environment variables:

- `LANGUARD_DATABASE_DSN` (PDO PostgreSQL DSN, for example `pgsql:host=127.0.0.1;port=5432;dbname=languard`)
- `LANGUARD_DATABASE_USER`
- `LANGUARD_DATABASE_PASSWORD`
- `LANGUARD_REDIS_HOST`
- `LANGUARD_REDIS_PORT` (optional; defaults to `6379`)

The readiness endpoint does not return connection details or credentials. Keep the password in the service environment or a protected secret store; do not commit it.

## PostgreSQL migrations

The migration CLI uses separate credentials from the web runtime. Configure `LANGUARD_MIGRATION_DATABASE_DSN`, `LANGUARD_MIGRATION_DATABASE_USER`, and `LANGUARD_MIGRATION_DATABASE_PASSWORD`, then run:

```sh
php bin/migrate.php
```

Migration files use the ordered `YYYYMMDDHHMMSS_name.sql` format in `database/migrations/`. Each file runs in its own transaction and is recorded in `public.schema_migrations` with a SHA-256 checksum. The runner serializes concurrent runs with a PostgreSQL advisory lock and stops if an applied migration file has changed. Treat applied migration files as immutable; add a new migration for later changes.

The migration account needs schema creation and DDL privileges. The application runtime account should receive only the specific schema and table privileges it needs; it must not own schema objects or have general DDL privileges. Provision those accounts and grants through the server's database administration process. This runner does not implement rollback or create database roles.

The IAM schema migration defines individual user accounts, the eight baseline roles, and role grants with optional expiry and grantor attribution. The runtime database account needs the specific user, role, grant, and audit table privileges required by the application; it must not own those objects.

After migrations are applied, `bin/bootstrap-admin.php` can provision the first Platform Super Administrator exactly once. It requires the password on non-interactive standard input, hashes it with Argon2id, marks it for change at first sign-in, grants the initial role, and records an audit event in one transaction. Supply the password from an approved protected secret input; do not put it in a command argument or shell history.

## Authentication API

The versioned API provides:

- `GET /api/v1/auth/csrf` — starts an anonymous session and returns its CSRF token.
- `POST /api/v1/auth/login` — JSON body `{"username":"...","password":"..."}` and `X-CSRF-Token` header. Returns a session cookie and whether first-login password change is required.
- `GET /api/v1/auth/session` — returns the authenticated user, active role grants, and password-change status.
- `POST /api/v1/auth/password` — JSON body `{"current_password":"...","new_password":"..."}` and `X-CSRF-Token` header. Passwords must be 14–1024 bytes; successful change clears the first-login requirement.
- `POST /api/v1/auth/logout` — requires `X-CSRF-Token` and destroys the server-side session.
- `GET /api/v1/audit/events?limit=50` — returns recent audit metadata, requires the `audit.read` permission, and accepts limits from 1 to 100.

Login is limited to 20 attempts per client IP in 15 minutes, with a 15-minute account lock after five failed password attempts. The session uses an HTTP-only, SameSite=Strict cookie, strict session IDs, 30-minute idle expiry, and 15-minute ID rotation. Serve the application over HTTPS and ensure the web server sets `HTTPS=on` for TLS requests so the session cookie gets its Secure attribute. Configure the PHP session save directory with owner-only access. `must_change_password` is returned by the session endpoint; future protected application routes must deny access until it is false. Login rate-limit rows older than one hour are purged during login requests; broader audit-event retention remains a separate operational policy.

The RBAC migration seeds a permission catalog and role-to-permission mappings. `Authorization::requirePermission()` checks active, unexpired role grants in PostgreSQL and denies access when the account is inactive, temporarily locked, or still requires its first password change. Audit event responses omit the JSON details field.

The root page provides an accessible login and first-password-change form backed by the authentication API. After sign-in it shows only the authenticated account and assigned roles; no synthetic operational metrics are shown.

## Local runtime

Requires PHP 8.3+ with PDO_PGSQL for PostgreSQL readiness checks. In a new PowerShell session after installing PHP, start a local server with:

```sh
$env:LANGUARD_PHP_HOME = Split-Path (Get-Command php).Source
php -c tools/php-dev.ini -S 127.0.0.1:8080 -t public public/index.php
```

Firewall control and operational integrations are not implemented yet. The PostgreSQL migrations have not been applied or runtime-verified in this environment.

On Windows, `tools/php-dev.ini` enables the bundled PDO PostgreSQL driver for local development. The checked-in ini contains no credentials.

To create a local `languard` database with separate migration and runtime roles, run `.\tools\setup-local-postgres.ps1` in PowerShell. It prompts for the local PostgreSQL `postgres` password without echo, generates separate application role passwords, stores them in a user-only `.env.local` file excluded by `.gitignore`, applies migrations, and grants only the runtime table privileges this slice needs. Start the server with `.\tools\start-local.ps1`.

Create the initial platform administrator with `.\tools\bootstrap-local-admin.ps1`. It prompts for a separate application password without echo, requires at least 14 characters, and streams it to the bootstrap CLI over standard input. The account is flagged to change that password at first sign-in.
