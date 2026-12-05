-- Deterministic seed: fixed ids, fixed amounts, fixed timestamps. The reporting period is
-- November 2026 in Asia/Ho_Chi_Minh (UTC+7), and the data deliberately includes a visit at local
-- midnight on the first day and one 30 minutes before it, so a report that groups by the wrong
-- timezone gets a different answer.
SET search_path TO hospital;

INSERT INTO organization (id, name, timezone) VALUES
    (1, 'Phòng khám Đa khoa An Khang', 'Asia/Ho_Chi_Minh');

INSERT INTO department (id, organization_id, name, cost_centre) VALUES
    (1, 1, 'Nội tổng hợp', 'CC-100'),
    (2, 1, 'Nhi khoa', NULL);

INSERT INTO clinician (id, department_id, full_name, speciality) VALUES
    (1, 1, 'BS. Trần Minh Quân', 'Nội tiết'),
    (2, 2, 'BS. Lê Thu Hà', NULL);

INSERT INTO patient (id, code, full_name, birth_date, insurer_ref) VALUES
    (1, 'BN-0001', 'Nguyễn Văn An', '1979-04-12', 'HI-77301'),
    (2, 'BN-0002', 'Phạm Thị Bình', '1992-09-30', NULL),
    (3, 'BN-0003', 'Đỗ Gia Bảo', '2019-01-07', 'HI-55120');

-- 7 appointments: 6 attended, 1 cancelled. Local midnight boundary: 2026-10-31T17:00Z is
-- 2026-11-01T00:00+07 (inside the period) and 2026-10-31T16:30Z is 2026-10-31T23:30+07 (outside).
INSERT INTO appointment (id, patient_id, clinician_id, scheduled_at, status) VALUES
    (1, 1, 1, '2026-10-31T16:30:00Z', 'attended'),
    (2, 1, 1, '2026-10-31T17:00:00Z', 'attended'),
    (3, 2, 1, '2026-11-05T02:15:00Z', 'attended'),
    (4, 3, 2, '2026-11-12T03:00:00Z', 'attended'),
    (5, 3, 2, '2026-11-18T07:45:00Z', 'attended'),
    (6, 2, 2, '2026-11-20T01:30:00Z', 'cancelled'),
    (7, 1, 1, '2026-11-30T16:45:00Z', 'attended');

INSERT INTO encounter (id, appointment_id, department_id, started_at, discharged_at, note) VALUES
    (1, 1, 1, '2026-10-31T16:30:00Z', '2026-10-31T17:10:00Z', 'Tái khám trước kỳ báo cáo'),
    (2, 2, 1, '2026-10-31T17:00:00Z', '2026-10-31T17:50:00Z', NULL),
    (3, 3, 1, '2026-11-05T02:15:00Z', '2026-11-05T03:05:00Z', 'Khám nội tiết định kỳ'),
    (4, 4, 2, '2026-11-12T03:00:00Z', '2026-11-12T03:40:00Z', NULL),
    (5, 5, 2, '2026-11-18T07:45:00Z', NULL, 'Chưa hoàn tất thủ tục ra'),
    (6, 7, 1, '2026-11-30T16:45:00Z', '2026-11-30T17:20:00Z', NULL);

INSERT INTO service (id, code, name, unit_cost) VALUES
    (1, 'SV-CONS', 'Khám tổng quát', '250000.00'),
    (2, 'SV-LAB',  'Xét nghiệm máu', '180000.00'),
    (3, 'SV-ECHO', 'Siêu âm',        '420000.00');

-- Encounter 3 carries three services, one of them with quantity 2.
INSERT INTO encounter_service (id, encounter_id, service_id, quantity, amount) VALUES
    (1, 1, 1, 1, '250000.00'),
    (2, 2, 1, 1, '250000.00'),
    (3, 3, 1, 1, '250000.00'),
    (4, 3, 2, 2, '360000.00'),
    (5, 3, 3, 1, '420000.00'),
    (6, 4, 1, 1, '250000.00'),
    (7, 4, 2, 1, '180000.00'),
    (8, 5, 1, 1, '250000.00'),
    (9, 6, 3, 1, '420000.00');

INSERT INTO payer (id, name, kind) VALUES
    (1, 'Bảo hiểm Y tế Quốc gia', 'insurer'),
    (2, 'Người bệnh tự chi trả', 'self');

INSERT INTO invoice (id, encounter_id, issued_at, total) VALUES
    (1, 1, '2026-10-31T17:30:00Z', '250000.00'),
    (2, 2, '2026-10-31T18:00:00Z', '250000.00'),
    (3, 3, '2026-11-05T04:00:00Z', '1030000.00'),
    (4, 4, '2026-11-12T04:00:00Z', '430000.00'),
    (5, 5, '2026-11-18T09:00:00Z', '250000.00'),
    (6, 6, '2026-11-30T18:00:00Z', '420000.00');

-- Invoice 3 is split between the insurer and the patient; invoice 4 is insurer only; invoice 5 is
-- self-pay and only partly paid; invoice 6 was paid and then refunded in full.
INSERT INTO invoice_allocation (id, invoice_id, payer_id, amount) VALUES
    (1, 1, 2, '250000.00'),
    (2, 2, 1, '250000.00'),
    (3, 3, 1, '700000.00'),
    (4, 3, 2, '330000.00'),
    (5, 4, 1, '430000.00'),
    (6, 5, 2, '250000.00'),
    (7, 6, 2, '420000.00');

INSERT INTO payment (id, allocation_id, paid_at, amount, kind) VALUES
    (1, 1, '2026-10-31T17:40:00Z', '250000.00', 'payment'),
    (2, 2, '2026-11-02T03:00:00Z', '250000.00', 'payment'),
    (3, 3, '2026-11-10T03:00:00Z', '700000.00', 'payment'),
    (4, 4, '2026-11-05T04:30:00Z', '200000.00', 'payment'),
    (5, 5, '2026-11-15T02:00:00Z', '430000.00', 'payment'),
    (6, 6, '2026-11-20T06:00:00Z', '100000.00', 'payment'),
    (7, 7, '2026-11-30T18:30:00Z', '420000.00', 'payment'),
    (8, 7, '2026-12-01T02:00:00Z', '420000.00', 'refund');
