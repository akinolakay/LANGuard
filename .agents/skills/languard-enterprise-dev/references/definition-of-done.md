# LANGuard Enterprise™ — Definition of Done and Verification

## Evidence standard

For every task, report only what was observed or executed. Distinguish:
- Implemented.
- Tested and passed.
- Tested and failed.
- Not tested.
- Blocked or unavailable.

A code change, design document, mock-up, generated migration, or syntax check is not by itself proof of production readiness.

## Minimum verification by change type

### PHP changes
- `php -v` confirms supported runtime.
- `php -l` on changed PHP files or project-wide lint command.
- Unit/integration tests relevant to the change.
- Static analysis/linting if configured.
- Review exception handling and output escaping.

### Database changes
- Apply migrations to a disposable PostgreSQL 17+ database.
- Verify migration ledger and checksums.
- Test constraints, foreign keys, rollback limitations and data preservation.
- Inspect query plans for material query changes.
- Never test destructive changes against production data without explicit approval and a verified recovery plan.

### Authentication and authorisation
- Test unauthenticated access denial.
- Test role and permission boundaries on server endpoints.
- Test session rotation, expiry and revocation.
- Test lockout/rate limiting and MFA flows.
- Test privilege escalation and self-assignment attempts.

### Firewall and network changes
- Validate generated nftables policy before applying.
- Preserve a known-good snapshot and rollback path.
- Test staged confirmation and recovery.
- Verify application/database failure does not stop enforcement.
- Do not apply remote-management changes without a safe recovery path.

### Endpoint/NAC/MailGuard integrations
- Test unavailable, malformed, expired and unauthorised credentials.
- Test retry, duplicate delivery/event handling and service outages.
- Do not represent an integration as active until a real endpoint/service exchange succeeds.
- Document infrastructure prerequisites.

### UI changes
- Verify all controls have real behaviour.
- Verify server-side permission enforcement.
- Test loading, empty, error and success states.
- Check keyboard use, labels, responsive behaviour and contrast.

## Security review checklist

- No secrets in source, logs, test fixtures, screenshots or commits.
- No SQL interpolation of untrusted values.
- No arbitrary shell execution from HTTP requests or user-editable configuration.
- No PHP web process running as root.
- No unrestricted runtime database DDL.
- No frontend-only authorisation.
- No plaintext password, token, MFA secret or recovery code storage.
- No unsafe mass assignment or unvalidated JSON configuration.
- No destructive migration without explicit approval.
- No fake success state or fabricated telemetry.
- No loss of audit/security provenance.

## Completion report

Use:

### Implemented
Concrete files and behaviour.

### Verification
Exact commands and observed results.

### Remaining risks or limitations
Specific unresolved issues.

### Next step
One logical next implementation task.
