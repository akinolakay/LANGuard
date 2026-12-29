# LANGuard Enterprise™ — Implementation Roadmap

Use this roadmap to sequence software work. It is not a requirement to finish every item in one task. Inspect the actual repository first and update the sequence based on existing implementation.

## Stage 0 — Repository and environment reconnaissance

- Inspect repository, Git status, instructions, runtime versions, dependencies and tests.
- Identify what is already implemented.
- Confirm PHP 8.3+, PostgreSQL 17+, Redis availability, and Ubuntu deployment assumptions.
- Do not scaffold a replacement application if a valid project already exists.

## Stage 1 — Application foundation

- Minimal native PHP application structure and PSR-4 autoloading.
- Environment configuration and secret handling.
- Front controller, routing, request/response handling, error handling.
- Logging with correlation IDs and secret redaction.
- Health/readiness endpoints that report actual dependency state.
- Secure default HTTP headers and CSRF strategy for browser mutations.
- Local development and test instructions.

## Stage 2 — Database foundation

- PostgreSQL connection through PDO_PGSQL.
- Separate migration and runtime credentials.
- Small migration runner with checksums and migration ledger.
- Initial schema and transaction conventions.
- Integration tests against PostgreSQL 17+.

## Stage 3 — IAM vertical slice

- Secure Platform Super Administrator bootstrap.
- Login/logout, password change, Argon2id, rate limiting and lockout.
- Session storage, rotation, expiry and revocation.
- TOTP MFA and hashed recovery codes.
- RBAC roles, permissions and backend middleware/policies.
- Audit events for security-sensitive changes.
- Tests for unauthorised access and privilege escalation.

## Stage 4 — Administration shell and dashboard

- Authenticated application shell and navigation.
- Role-specific dashboard access.
- Real health and operational data only.
- Empty, loading, error and unavailable states.
- No fabricated metrics.

## Stage 5 — Network inventory and configuration model

- Detect and inventory interfaces without assuming interface names.
- Model six NIC roles as configurable assignments.
- VLAN, subnet, address, zone, WAN and route records.
- Read-only discovery first; do not apply risky network changes prematurely.
- Network configuration preview and validation.

## Stage 6 — Native firewall control plane

- Define constrained policy model.
- Build policy validation and compilation.
- Implement privileged local helper with explicit operations and strict input validation.
- Snapshot, staged deployment, health checks, commit and rollback.
- Verify last-known-good boot recovery.
- Test application/database outage while firewall remains active.
- Test management lockout prevention and local recovery.

## Stage 7 — NAC

- FreeRADIUS integration and client configuration.
- Authentication/accounting event ingestion.
- 802.1X policy and compatible switch/AP assumptions.
- Guest and quarantine workflows.
- Credential protection and audit.

## Stage 8 — Endpoint management

- Go agent identity and secure enrolment.
- Revocable per-agent credentials.
- Heartbeat, inventory, health and policy retrieval.
- Device security event ingestion.
- Controlled quarantine coordination.
- Windows/Linux packaging, update and rollback tests.

## Stage 9 — Internet access management

- User/device/department policy assignments.
- Web category and filtering policy integration.
- Bandwidth and quota enforcement.
- Time schedules and usage accounting.
- Clearly identify traffic that cannot be inspected due to network topology or encryption.

## Stage 10 — MailGuard

- Postfix/Rspamd/ClamAV/DLP service integration.
- Explicit mail-flow onboarding and routing.
- Message metadata, recipient relationships and per-recipient delivery events.
- Quarantine, inspection and DLP workflows.
- Separate permissions for metadata, message content and attachments.
- Privacy, retention and audit controls.

## Stage 11 — Security intelligence

- Suricata event ingestion.
- Normalised event model and provenance.
- Many-to-many alert/event correlation.
- Incident workflow and assignment.
- Governed response actions and audit.
- Monitor-only mode and performance validation for inline IPS.

## Stage 12 — Analytics and reporting

- Operational dashboards based on real sources.
- Time-series and event query performance.
- Export and scheduled reporting.
- Role-aware access and audit.

## Stage 13 — Production hardening

- Threat modelling and security review.
- Dependency and vulnerability scanning.
- Backup encryption and restore drills.
- Upgrade and rollback procedures.
- Load, concurrency, throughput and soak testing.
- Service failure and recovery testing.
- Firewall independence verification.
- Installation, monitoring and operational runbooks.
- UAT with documented acceptance criteria.

## Release gate

Do not call the platform production-ready until deployment, security, backup/restore, performance, failover, recovery, access-control and operational tests have passed with recorded evidence. Distinguish a working prototype, pilot deployment, and production release.
