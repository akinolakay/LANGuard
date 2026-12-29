CREATE SCHEMA IF NOT EXISTS languard;

CREATE TABLE languard.audit_events (
    event_id UUID PRIMARY KEY,
    occurred_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actor_id UUID,
    event_type TEXT NOT NULL,
    resource_type TEXT,
    resource_id TEXT,
    request_id UUID,
    outcome TEXT NOT NULL,
    details JSONB NOT NULL DEFAULT '{}'::jsonb,
    CONSTRAINT audit_event_type_not_blank CHECK (length(trim(event_type)) > 0),
    CONSTRAINT audit_event_outcome_not_blank CHECK (length(trim(outcome)) > 0),
    CONSTRAINT audit_event_details_object CHECK (jsonb_typeof(details) = 'object')
);

CREATE INDEX audit_events_occurred_at_idx ON languard.audit_events (occurred_at DESC);
CREATE INDEX audit_events_actor_occurred_at_idx ON languard.audit_events (actor_id, occurred_at DESC);
