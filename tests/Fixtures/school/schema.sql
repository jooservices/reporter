-- The school reference database: a fictional institution shaped so that a term report has to deal
-- with cross-term enrolment, absence, withdrawal, a changed grade, a partial fee payment, a credit
-- adjustment and optional fields.
DROP SCHEMA IF EXISTS school CASCADE;
CREATE SCHEMA school;
SET search_path TO school;

CREATE TABLE institution (
    id       integer PRIMARY KEY,
    name     text NOT NULL,
    timezone text NOT NULL
);

CREATE TABLE term (
    id             integer PRIMARY KEY,
    institution_id integer NOT NULL REFERENCES institution (id),
    name           text NOT NULL,
    starts_on      date NOT NULL,
    ends_on        date NOT NULL
);

CREATE TABLE instructor (
    id        integer PRIMARY KEY,
    full_name text NOT NULL,
    email     text
);

CREATE TABLE course (
    id       integer PRIMARY KEY,
    code     text NOT NULL UNIQUE,
    name     text NOT NULL,
    credits  integer NOT NULL CHECK (credits > 0)
);

CREATE TABLE class (
    id            integer PRIMARY KEY,
    term_id       integer NOT NULL REFERENCES term (id),
    course_id     integer NOT NULL REFERENCES course (id),
    instructor_id integer NOT NULL REFERENCES instructor (id),
    room          text
);

CREATE TABLE student (
    id         integer PRIMARY KEY,
    code       text NOT NULL UNIQUE,
    full_name  text NOT NULL,
    birth_date date NOT NULL,
    cohort     text NOT NULL
);

CREATE TABLE guardian (
    id         integer PRIMARY KEY,
    student_id integer NOT NULL REFERENCES student (id),
    full_name  text NOT NULL,
    phone      text
);

CREATE TABLE enrollment (
    id           integer PRIMARY KEY,
    class_id     integer NOT NULL REFERENCES class (id),
    student_id   integer NOT NULL REFERENCES student (id),
    enrolled_on  date NOT NULL,
    withdrawn_on date,
    UNIQUE (class_id, student_id)
);

CREATE TABLE attendance (
    id            integer PRIMARY KEY,
    enrollment_id integer NOT NULL REFERENCES enrollment (id),
    session_on    date NOT NULL,
    status        text NOT NULL CHECK (status IN ('present', 'absent', 'excused')),
    UNIQUE (enrollment_id, session_on)
);

CREATE TABLE assessment (
    id       integer PRIMARY KEY,
    class_id integer NOT NULL REFERENCES class (id),
    name     text NOT NULL,
    weight   numeric(5, 2) NOT NULL
);

CREATE TABLE grade (
    id            integer PRIMARY KEY,
    assessment_id integer NOT NULL REFERENCES assessment (id),
    enrollment_id integer NOT NULL REFERENCES enrollment (id),
    score         numeric(5, 2) NOT NULL,
    recorded_at   timestamptz NOT NULL,
    superseded_by integer REFERENCES grade (id),
    UNIQUE (assessment_id, enrollment_id, recorded_at)
);

CREATE TABLE tuition_invoice (
    id         integer PRIMARY KEY,
    student_id integer NOT NULL REFERENCES student (id),
    term_id    integer NOT NULL REFERENCES term (id),
    issued_on  date NOT NULL,
    total      numeric(12, 2) NOT NULL
);

CREATE TABLE adjustment (
    id         integer PRIMARY KEY,
    invoice_id integer NOT NULL REFERENCES tuition_invoice (id),
    reason     text NOT NULL,
    amount     numeric(12, 2) NOT NULL
);

CREATE TABLE fee_payment (
    id         integer PRIMARY KEY,
    invoice_id integer NOT NULL REFERENCES tuition_invoice (id),
    paid_on    date NOT NULL,
    amount     numeric(12, 2) NOT NULL
);
