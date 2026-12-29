CREATE TABLE languard.users (
    user_id UUID PRIMARY KEY,
    username TEXT NOT NULL,
    email TEXT,
    display_name TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    account_status TEXT NOT NULL DEFAULT 'active',
    must_change_password BOOLEAN NOT NULL DEFAULT TRUE,
    failed_login_count INTEGER NOT NULL DEFAULT 0,
    locked_until TIMESTAMPTZ,
    password_changed_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT users_username_not_blank CHECK (length(trim(username)) > 0),
    CONSTRAINT users_email_not_blank CHECK (email IS NULL OR length(trim(email)) > 0),
    CONSTRAINT users_display_name_not_blank CHECK (length(trim(display_name)) > 0),
    CONSTRAINT users_password_hash_not_blank CHECK (length(trim(password_hash)) > 0),
    CONSTRAINT users_account_status_valid CHECK (account_status IN ('active', 'disabled', 'locked')),
    CONSTRAINT users_failed_login_count_nonnegative CHECK (failed_login_count >= 0)
);

CREATE UNIQUE INDEX users_username_case_insensitive_idx ON languard.users (lower(username));
CREATE UNIQUE INDEX users_email_case_insensitive_idx ON languard.users (lower(email)) WHERE email IS NOT NULL;

CREATE TABLE languard.roles (
    role_id UUID PRIMARY KEY,
    role_key TEXT NOT NULL UNIQUE,
    role_name TEXT NOT NULL,
    description TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT roles_key_not_blank CHECK (length(trim(role_key)) > 0),
    CONSTRAINT roles_name_not_blank CHECK (length(trim(role_name)) > 0)
);

CREATE TABLE languard.user_role_grants (
    user_id UUID NOT NULL REFERENCES languard.users (user_id) ON DELETE RESTRICT,
    role_id UUID NOT NULL REFERENCES languard.roles (role_id) ON DELETE RESTRICT,
    granted_by UUID REFERENCES languard.users (user_id) ON DELETE RESTRICT,
    granted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMPTZ,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT user_role_grant_expiry_after_grant CHECK (expires_at IS NULL OR expires_at > granted_at)
);

CREATE INDEX user_role_grants_role_idx ON languard.user_role_grants (role_id, user_id);
CREATE INDEX user_role_grants_expiry_idx ON languard.user_role_grants (expires_at) WHERE expires_at IS NOT NULL;

INSERT INTO languard.roles (role_id, role_key, role_name, description) VALUES
    ('00000000-0000-4000-8000-000000000001', 'platform_super_admin', 'Platform Super Administrator', 'Full platform authority, including direct role grants.'),
    ('00000000-0000-4000-8000-000000000002', 'platform_admin', 'Platform Administrator', 'Platform administration within assigned permissions.'),
    ('00000000-0000-4000-8000-000000000003', 'network_admin', 'Network Administrator', 'Network and access administration.'),
    ('00000000-0000-4000-8000-000000000004', 'security_admin', 'Security Administrator', 'Security operations and incident administration.'),
    ('00000000-0000-4000-8000-000000000005', 'user_admin', 'User Administrator', 'User lifecycle administration within assigned permissions.'),
    ('00000000-0000-4000-8000-000000000006', 'email_security_admin', 'Email Security Administrator', 'MailGuard administration within assigned permissions.'),
    ('00000000-0000-4000-8000-000000000007', 'auditor', 'Auditor', 'Read access to authorised audit and compliance records.'),
    ('00000000-0000-4000-8000-000000000008', 'executive_viewer', 'Executive Viewer', 'Read access to authorised executive reporting.');
