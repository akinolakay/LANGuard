CREATE TABLE languard.auth_login_attempts (
    attempt_id UUID PRIMARY KEY,
    client_ip INET NOT NULL,
    succeeded BOOLEAN NOT NULL,
    attempted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX auth_login_attempts_ip_time_idx
    ON languard.auth_login_attempts (client_ip, attempted_at DESC);

CREATE INDEX auth_login_attempts_time_idx
    ON languard.auth_login_attempts (attempted_at);
