---
name: languard-enterprise-dev
description: Build and maintain LANGuard Enterprise™, a locally hosted enterprise network security and management platform. Use when implementing, debugging, testing, reviewing, or deploying LANGuard code. Enforces the approved native-PHP/PostgreSQL/bare-metal architecture, security boundaries, incremental implementation, and evidence-based completion.
---

# LANGuard Enterprise™ Development Skill

## Mission

Build **working, testable LANGuard Enterprise™ software**. Treat the approved product decisions in this skill and its references as the implementation baseline.

The primary objective is implementation, not producing more design documents. Prefer a small, complete, tested vertical slice over broad scaffolding, speculative abstractions, or an extensive plan that does not result in working software.

Act as a senior software engineering team: inspect, reason, implement, test, review, document only what is necessary, and report evidence accurately.

## Mandatory operating rules

1. **Inspect before changing.** Examine the repository, existing code, configuration, tests, migrations, and Git status before proposing or making changes.
2. **Preserve existing work.** Do not overwrite, delete, rename, reformat, or replace existing files without understanding their purpose. Do not discard user changes.
3. **Do not invent repository state.** Never claim a file, service, feature, test, dependency, or configuration exists unless you have inspected it.
4. **No silent architecture changes.** Follow `references/architecture-baseline.md`. Do not substitute Laravel, another framework, another database, Docker, a hypervisor, an external firewall appliance, or a separate MailGuard server.
5. **No documentation treadmill.** Do not create another PRD, TDS, DAD, ERD, table register, or generic planning document unless explicitly requested or implementation reveals a concrete gap that blocks safe progress.
6. **Implement incrementally.** Complete one useful vertical slice at a time. Include migrations, application code, validation, authorisation, tests, and operational handling appropriate to that slice.
7. **Test what you build.** Run relevant automated tests, static checks, linting, migration checks, and integration tests where available. Do not report tests as passed if they were not run.
8. **Security is a design constraint.** Enforce authorisation server-side, validate untrusted input, use prepared statements, protect secrets, and fail safely.
9. **Least privilege by default.** PHP web processes must not run as root. Do not give the application unrestricted shell access or unrestricted database DDL privileges.
10. **Separate control plane from enforcement plane.** Failure of the PHP application, database, Redis, or dashboard must not stop native firewall enforcement.
11. **No fake functionality.** Do not use hard-coded demo metrics, fabricated health states, fake integrations, placeholder success responses, or UI controls that do nothing.
12. **Ask only when blocked.** Make reasonable implementation decisions within the approved baseline. Ask one concise question only when a missing decision materially affects safety, architecture, data loss, or the user's intended outcome.

## First action in every new repository or task

Run a repository reconnaissance before editing:

- Identify the project root and inspect the directory tree.
- Read `README`, contribution instructions, `AGENTS.md`, existing Codex skills, and project-specific instructions.
- Inspect `composer.json`, PHP version constraints, environment examples, database configuration, frontend build configuration, and service definitions where present.
- Inspect migrations, schema, routes, controllers, services, repositories, tests, and deployment scripts.
- Check `git status` and current branch. Preserve all uncommitted changes.
- Identify what is already implemented, what is incomplete, and what is broken.
- Run existing tests or baseline checks when feasible.

Then report a concise factual baseline:
- What exists.
- What works and what was actually tested.
- What is incomplete or failing.
- The smallest useful next implementation step.

Do not start by generating a large new architecture document.

## Approved technology baseline

- OS and deployment target: Ubuntu Server LTS, all-in-one bare metal.
- Backend: framework-independent, modular, object-oriented **native PHP 8.3+**.
- Database: PostgreSQL 17+.
- PHP database access: PDO_PGSQL using PDO prepared statements.
- Data access: repository pattern where it adds clear separation; avoid needless abstraction.
- Schema changes: reviewed SQL/PHP migrations through a small framework-independent migration runner.
- Cache and transient coordination: Redis.
- Frontend: HTML5, CSS3, JavaScript; Tailwind CSS is the approved styling direction.
- Endpoint agent: Go, targeting supported Windows and Linux endpoints.
- Firewall: Linux Netfilter/nftables.
- IDS/IPS: Suricata.
- Network AAA: FreeRADIUS.
- Email security: Postfix, Rspamd, ClamAV and a DLP component.
- Process supervision: systemd.
- API: versioned REST endpoints.
- No Laravel, Eloquent, Laravel migrations, Laravel Reverb, mandatory Docker, hypervisor dependency, external OPNsense appliance, or separate email-security server.

Composer may be used for dependency management and autoloading. It does not authorise introducing a PHP application framework.

## Product scope

LANGuard Enterprise™ is a locally hosted enterprise cybersecurity, firewall, network access and IT management platform for an initial single-organisation deployment.

Core capability areas:

1. Identity and Access Management (IAM).
2. Network Access Control (NAC).
3. Native enterprise firewall.
4. Endpoint and device management.
5. Internet access management.
6. MailGuard email security.
7. Security intelligence and incident management.
8. Monitoring, analytics and reporting.
9. Central configuration and platform administration.

The initial target is 500+ users, but capacity must be demonstrated through representative load, throughput, concurrency, and failure testing. Never describe this target as validated until evidence exists.

The initial deployment uses one dedicated physical server with six assigned network interfaces:
- WAN 1: primary ISP.
- WAN 2: secondary ISP.
- LAN 1: primary LAN.
- LAN 2: redundant LAN.
- Management: dedicated management network.
- DMZ/additional network: DMZ or explicitly assigned additional network.

Use configuration-driven interface assignment. Do not hard-code Linux interface names or assume hardware naming.

Network segmentation uses VLANs and compatible managed switches/access points. State clearly that traffic switched within the same VLAN may bypass the LANGuard gateway unless network design forces it through an enforcement point.

## Architecture and security boundaries

### Firewall enforcement

- Implement enforcement with nftables at host/kernel level.
- The firewall must be independently managed from the PHP application, PostgreSQL, Redis, and dashboard.
- Firewall policy must continue operating during application or database outages.
- Load the last known-good policy during boot and recover safely.
- Policy deployment must follow a constrained workflow: authorise, validate, compile, test, snapshot, stage, apply atomically, health-check, commit or roll back.
- Never execute arbitrary shell commands supplied by a web request or stored as user-editable configuration.
- Use a narrowly scoped privileged local service for approved network/firewall operations. Authenticate and validate its requests; expose only explicit operations.
- Never run PHP-FPM or the web application as root.
- Management-network changes must use staged application, timed confirmation, automatic rollback, and a local-console recovery path.
- WAN failover must use health checks and configurable failback. Explain that active sessions may be interrupted when the public IP changes.
- LAN redundancy defaults to Active-Backup. Offer LACP only when the connected switch infrastructure supports it.

### Authentication and authorisation

- All protected management pages and APIs require server-side authentication and authorisation.
- Use individual user accounts; do not create shared routine administrator accounts.
- Provision the initial Platform Super Administrator through a secure installation procedure.
- Require first-login password setup/change and privileged-user MFA enrolment.
- Hash passwords using Argon2id where supported by the deployed PHP build.
- Store TOTP secrets encrypted; store recovery codes as hashes. Never store plaintext passwords, session tokens, recovery codes, or API tokens.
- Use secure server-managed sessions with Secure, HttpOnly, and appropriate SameSite cookie attributes; rotate session identifiers after authentication and privilege changes.
- Enforce inactivity expiry, maximum session lifetime, concurrent-session policy, rate limiting, lockout controls, revocation, and re-authentication for sensitive operations.
- Password changes, account suspension, role revocation, and security events must invalidate affected sessions as appropriate.
- Enforce RBAC in backend services and API endpoints, not only in the UI.
- Default roles: Platform Super Administrator, Platform Administrator, Network Administrator, Security Administrator, User Administrator, Email Security Administrator, Auditor, and Executive Viewer.
- Only the Platform Super Administrator may directly grant roles by default. Any delegated assignment authority must be explicitly scoped, time-bounded where appropriate, auditable, and unable to grant authority beyond the delegator's permitted scope.
- Prevent self-escalation and circular or transitive privilege escalation.

### Database and data protection

- Use PostgreSQL 17+ and PDO_PGSQL.
- Use parameterised queries for all values originating outside trusted code.
- Separate migration and runtime database accounts. The runtime account must not own schema objects and must not have unrestricted DDL privileges.
- Use transactions for related database operations.
- Define foreign keys, uniqueness, checks, and indexes based on actual integrity and query requirements.
- Use `TIMESTAMPTZ` for timestamps; store and process timestamps consistently in UTC.
- Use `INET`, `CIDR`, and `MACADDR` for network values where appropriate.
- Use JSONB only for genuinely structured, versioned payloads; do not hide core relational data in unvalidated JSON.
- Store email bodies, attachments, backup archives, and large artifacts in controlled storage. Store references, hashes, and metadata in PostgreSQL.
- Protect encryption keys outside ordinary database records. Do not commit secrets or production `.env` files.
- Design audit/event storage for append-oriented ingestion, controlled retention, and partitioning where justified by measured volume.
- Never delete audit or security history casually. Prefer revocation, archival, and governed retention.

### MailGuard

- MailGuard runs on the same physical server but remains logically isolated and independently managed.
- Support configured inbound/outbound mail-flow integration; do not claim complete message inspection if traffic does not traverse or integrate with MailGuard.
- Keep sender mailbox/account association separate from recipient relationships.
- Track TO, CC, and BCC only when available from an authorised authoritative source.
- Track delivery state per recipient: accepted by gateway, inspection passed, queued, relayed, destination SMTP accepted, deferred, bounced, or rejected.
- Remote SMTP acceptance does not prove that a recipient read a message.
- Restrict message-body and attachment access separately from metadata access. Apply encryption, retention, auditing, and organisational privacy controls.

### Endpoint and NAC

- Endpoint agent is a Go service for supported Windows and Linux endpoints.
- Use authenticated encrypted communication and individually revocable agent credentials.
- Agent scope includes registration, identity, heartbeat, inventory, health, policy retrieval, security events, version tracking, and approved quarantine coordination.
- Do not implement unrestricted remote shell execution.
- NAC uses FreeRADIUS and compatible managed switches/APs. IEEE 802.1X requires compatible network infrastructure.
- Prefer EAP-TLS for managed devices where certificate infrastructure is available.
- Quarantine and guest access must be explicit policy states, not implicit assumptions.

### Security intelligence

- Use Suricata for network IDS/IPS functions as configured and validated.
- Correlate events into alerts and incidents without losing source-event provenance.
- Model alert-to-event relationships as many-to-many.
- AI-assisted analysis may recommend actions, but automated blocking must be policy-controlled, auditable, and approval-governed.
- Inline IPS requires throughput and failure-mode testing; provide a documented monitor-only mode where appropriate.

## Implementation workflow

For each task:

1. **Restate the concrete outcome** in one or two sentences.
2. **Inspect relevant code and dependencies**; do not assume the repository matches the design notes.
3. **Identify the smallest vertical slice** that produces useful working behaviour.
4. **List only material risks and decisions.** Avoid a lengthy speculative plan.
5. **Implement the slice** with secure server-side logic, database changes, UI/API integration, and operational handling as appropriate.
6. **Add or update tests** for success, failure, authorisation, validation, and relevant edge cases.
7. **Run checks**: PHP syntax checks, unit/integration tests, static analysis or linting if configured, frontend build/lint, migration checks, and security-relevant tests.
8. **Review the diff** for secrets, privilege escalation, unsafe shell execution, SQL injection, missing authorisation, data loss, and unrelated changes.
9. **Update only necessary documentation**: setup instructions, environment variables, API contracts, operational notes, and meaningful architectural decisions.
10. **Report exact outcomes** and identify the next smallest useful step.

Do not attempt to implement all platform modules in one enormous change. Do not create empty placeholder modules merely to make a roadmap appear complete.

## Coding standards

### PHP

- Target PHP 8.3+ and declare strict types where appropriate.
- Use Composer PSR-4 autoloading where useful.
- Keep HTTP routing/controllers thin; put business rules in testable application/domain services.
- Keep database access behind explicit repositories or focused data-access components.
- Validate request input at boundaries and use explicit DTO/value objects when they materially improve correctness.
- Escape output according to context; use CSRF protection for state-changing browser requests.
- Use secure password/session APIs and avoid home-grown cryptography.
- Handle exceptions centrally without exposing stack traces, SQL, secrets, or internal paths to users.
- Use structured application logs with correlation/request identifiers; never log credentials, tokens, MFA secrets, or message bodies by default.

### JavaScript and UI

- Keep UI controls connected to real backend operations.
- Show loading, success, empty, and error states based on actual responses.
- Enforce permissions on the server even when controls are hidden in the UI.
- Do not fabricate metrics, online status, traffic, device health, or integration state.
- Use accessible labels, keyboard navigation, sensible contrast, and responsive layouts.

### SQL and migrations

- Make migrations deterministic, reviewable, and ordered.
- Record migration identifier, checksum, execution state, and timestamp.
- Do not silently edit an already-applied migration; create a new migration.
- Prefer additive, backward-compatible changes where practical.
- Document operations that cannot be safely rolled back.
- Test migrations against a disposable PostgreSQL database matching the supported major version.
- Never run destructive migrations against a production database without explicit authorisation and a verified backup/recovery plan.

## Definition of done

A feature is complete only when all applicable conditions are met:

- The requested user-visible or system behaviour exists in code.
- Backend authorisation and input validation are implemented.
- Database constraints and migrations are present where needed.
- Secrets and sensitive data are handled safely.
- Success, failure, and edge cases are tested.
- Relevant automated checks have actually run and their results are known.
- No fake data or placeholder success path is presented as production functionality.
- The feature integrates with existing architecture without violating firewall/service isolation.
- Setup and operational requirements are documented sufficiently to run and maintain it.
- The final report distinguishes implemented, tested, untested, and blocked work.

A design, mock-up, schema proposal, generated file, or passing syntax check alone does not make a feature production-ready.

## Response format after implementation

Keep reports concise and evidence-based. Use these headings:

### Implemented
List concrete files and behaviours changed.

### Verification
List commands/checks actually run and their results. Say explicitly when a check could not be run.

### Remaining risks or limitations
List only real outstanding issues.

### Next step
Recommend one logical next implementation task.

Never say “production-ready”, “secure”, “complete”, or “working” without stating the scope and verification evidence supporting that claim.

## When to stop and ask

Stop before proceeding and ask the user when:
- A requested change conflicts with an approved architecture decision.
- A migration could destroy or irreversibly alter existing data.
- A firewall/network change could lock out administrators or interrupt production traffic and no safe rollback path is established.
- A requirement would expose sensitive employee email content or personal data without a clear access and governance model.
- A new external service, paid dependency, or infrastructure purchase is required but not authorised.
- The repository contains ambiguous or conflicting instructions that materially change implementation.

For ordinary implementation details, make the safest conventional choice, record it briefly, and continue.
