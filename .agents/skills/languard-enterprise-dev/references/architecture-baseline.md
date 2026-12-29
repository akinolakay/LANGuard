# LANGuard Enterprise™ — Approved Architecture Baseline

This reference records the approved decisions available at the time this skill was prepared. It is an implementation baseline, not a claim that any feature has already been built or deployed.

## Product and deployment

- Product: LANGuard Enterprise™.
- Initial deployment: one organisation, locally hosted, one dedicated physical server.
- Deployment model: Ubuntu Server LTS installed directly on bare metal.
- Initial capacity objective: 500+ users, subject to measured performance and throughput validation.
- Core firewall and security enforcement must continue locally without continuous internet access, subject to local infrastructure and configured dependencies.
- No mandatory Docker, hypervisor, external OPNsense appliance, separate firewall gateway hardware, or separate MailGuard server.

## Approved stack

| Layer | Decision |
|---|---|
| OS | Ubuntu Server LTS |
| Backend | Native, framework-independent PHP 8.3+ |
| Database | PostgreSQL 17+ |
| PHP database driver | PDO_PGSQL |
| Cache | Redis |
| Frontend | HTML5, CSS3, JavaScript |
| CSS | Tailwind CSS |
| Endpoint agent | Go |
| Firewall | nftables |
| IDS/IPS | Suricata |
| AAA/NAC | FreeRADIUS |
| Email | Postfix, Rspamd, ClamAV, DLP engine |
| Service manager | systemd |
| API | Versioned REST |

Composer is permitted for autoloading and dependencies. Laravel, Eloquent, Laravel migrations, and Laravel Reverb are not approved.

## Network interfaces

Six physical NIC roles:

1. WAN 1 — primary ISP.
2. WAN 2 — secondary ISP.
3. LAN 1 — primary LAN.
4. LAN 2 — redundant LAN.
5. Management — dedicated management network.
6. DMZ/additional — DMZ or other explicitly assigned network.

Assignments must be configurable and must not assume specific Linux interface names.

WAN failover includes health checks and configurable failback. Active sessions may be interrupted when public IP changes. LAN redundancy defaults to Active-Backup; LACP is optional only where switch support is confirmed.

VLANs and managed switches/APs provide segmentation. Same-VLAN switched traffic may bypass the gateway unless the network is designed to force inspection.

## Firewall independence

- Native nftables enforcement at host/kernel level.
- Enforcement independent of PHP, PostgreSQL, Redis, and the dashboard.
- Last known-good policy loaded at boot.
- Constrained privileged configuration service; no arbitrary shell execution from the web application.
- Validate, compile, test, snapshot, stage, apply, health-check, commit or rollback.
- PHP web processes never run as root.
- Management network changes use timed confirmation and automatic rollback.

## IAM baseline

- Individual accounts; no shared routine admin accounts.
- Secure initial Platform Super Administrator provisioning.
- First-login password setup/change and MFA enrolment.
- Argon2id password hashing.
- TOTP secrets encrypted; recovery codes hashed.
- Secure server-managed sessions, cookie protections, identifier rotation, expiry and revocation.
- Backend-enforced RBAC.
- Roles: Platform Super Administrator, Platform Administrator, Network Administrator, Security Administrator, User Administrator, Email Security Administrator, Auditor, Executive Viewer.
- Only Platform Super Administrator may directly grant roles by default. Narrow delegation is explicit, bounded and audited.

## Core modules

1. IAM.
2. NAC.
3. Enterprise Firewall.
4. Endpoint and Device Management.
5. Internet Access Management.
6. MailGuard.
7. Security Intelligence.
8. Monitoring, Analytics and Reporting.
9. Central Configuration Management and Platform Administration.

## Module-specific constraints

### NAC
FreeRADIUS, RADIUS authentication/authorisation/accounting, IEEE 802.1X, compatible managed switches/APs, EAP-TLS preferred for managed devices where feasible, guest access and quarantine.

### Endpoint
Go agent for Windows/Linux; registration, identity, heartbeat, inventory, health, policy retrieval, security events, version tracking, revocable credentials. No unrestricted remote shell execution.

### MailGuard
Same physical server, logically isolated. Postfix, Rspamd, ClamAV and DLP. Complete inspection requires configured mail-flow routing, journaling or provider integration. Track recipients separately and delivery state per recipient. Destination SMTP acceptance does not prove a message was read. Message bodies and attachments are separately controlled and stored outside ordinary relational metadata.

### Security intelligence
Suricata, event correlation, threat intelligence, alerts, incidents and governed response. Alerts and events have a many-to-many relationship. AI recommendations do not automatically authorise blocking.

### Configuration management
Desired, validated, applied and observed states are distinct. Workflow: permission check, schema validation, preview/diff, snapshot, approval where required, stage, health check, apply, verify, commit or rollback. Sensitive network changes require timed confirmation and rollback.

## Documentation already produced (not necessarily implemented)

- LANG-PRD-001 v1.2 — Product Requirements Document.
- LANG-TDS-001 v1.3 — Technical Design Specification.
- LANG-DAD-001 v1.1 — Database Architecture and Design.
- LANG-ERD-001 v1.0 — Entity Relationship Diagram Specification.
- LANG-DB-SCHEMA-001 v1.0 — Database Schema and Table Register (proposed baseline).

These documents should be consulted if present in the repository or supplied by the user. Do not assume their full contents are available merely because their titles are known. If the files are absent, proceed from this concise baseline and ask for a source document only when its exact contents are necessary to resolve a material conflict.
