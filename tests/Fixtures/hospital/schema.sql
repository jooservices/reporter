-- The hospital reference database: a fictional outpatient organisation, shaped so that a report has
-- to deal with multi-service encounters, cancellations, split payers, partial payments, refunds,
-- optional fields and a local-midnight boundary.
DROP SCHEMA IF EXISTS hospital CASCADE;
CREATE SCHEMA hospital;
SET search_path TO hospital;

CREATE TABLE organization (
    id            integer PRIMARY KEY,
    name          text NOT NULL,
    timezone      text NOT NULL
);

CREATE TABLE department (
    id              integer PRIMARY KEY,
    organization_id integer NOT NULL REFERENCES organization (id),
    name            text NOT NULL,
    cost_centre     text
);

CREATE TABLE clinician (
    id            integer PRIMARY KEY,
    department_id integer NOT NULL REFERENCES department (id),
    full_name     text NOT NULL,
    speciality    text
);

CREATE TABLE patient (
    id          integer PRIMARY KEY,
    code        text NOT NULL UNIQUE,
    full_name   text NOT NULL,
    birth_date  date NOT NULL,
    insurer_ref text
);

CREATE TABLE appointment (
    id            integer PRIMARY KEY,
    patient_id    integer NOT NULL REFERENCES patient (id),
    clinician_id  integer NOT NULL REFERENCES clinician (id),
    scheduled_at  timestamptz NOT NULL,
    status        text NOT NULL CHECK (status IN ('booked', 'attended', 'cancelled'))
);

CREATE TABLE encounter (
    id             integer PRIMARY KEY,
    appointment_id integer NOT NULL UNIQUE REFERENCES appointment (id),
    department_id  integer NOT NULL REFERENCES department (id),
    started_at     timestamptz NOT NULL,
    discharged_at  timestamptz,
    note           text
);

CREATE TABLE service (
    id        integer PRIMARY KEY,
    code      text NOT NULL UNIQUE,
    name      text NOT NULL,
    unit_cost numeric(12, 2) NOT NULL
);

CREATE TABLE encounter_service (
    id           integer PRIMARY KEY,
    encounter_id integer NOT NULL REFERENCES encounter (id),
    service_id   integer NOT NULL REFERENCES service (id),
    quantity     integer NOT NULL CHECK (quantity > 0),
    amount       numeric(12, 2) NOT NULL
);

CREATE TABLE payer (
    id   integer PRIMARY KEY,
    name text NOT NULL,
    kind text NOT NULL CHECK (kind IN ('insurer', 'self'))
);

CREATE TABLE invoice (
    id           integer PRIMARY KEY,
    encounter_id integer NOT NULL REFERENCES encounter (id),
    issued_at    timestamptz NOT NULL,
    total        numeric(12, 2) NOT NULL
);

CREATE TABLE invoice_allocation (
    id         integer PRIMARY KEY,
    invoice_id integer NOT NULL REFERENCES invoice (id),
    payer_id   integer NOT NULL REFERENCES payer (id),
    amount     numeric(12, 2) NOT NULL
);

CREATE TABLE payment (
    id            integer PRIMARY KEY,
    allocation_id integer NOT NULL REFERENCES invoice_allocation (id),
    paid_at       timestamptz NOT NULL,
    amount        numeric(12, 2) NOT NULL,
    kind          text NOT NULL CHECK (kind IN ('payment', 'refund'))
);
