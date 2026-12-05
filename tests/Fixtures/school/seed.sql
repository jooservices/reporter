-- Deterministic seed. The reported term is "Học kỳ 1 2026-2027"; the previous term exists so that a
-- cross-term enrolment and a term filter can both be proved.
SET search_path TO school;

INSERT INTO institution (id, name, timezone) VALUES
    (1, 'Trường THPT Nguyễn Hiền', 'Asia/Ho_Chi_Minh');

INSERT INTO term (id, institution_id, name, starts_on, ends_on) VALUES
    (1, 1, 'Học kỳ 2 2025-2026', '2026-01-05', '2026-05-29'),
    (2, 1, 'Học kỳ 1 2026-2027', '2026-09-07', '2026-12-18');

INSERT INTO instructor (id, full_name, email) VALUES
    (1, 'Cô Nguyễn Thị Mai', 'mai.nguyen@example.edu.vn'),
    (2, 'Thầy Hoàng Đức Long', NULL);

INSERT INTO course (id, code, name, credits) VALUES
    (1, 'MATH-11', 'Toán 11', 4),
    (2, 'LIT-11',  'Ngữ văn 11', 3),
    (3, 'PHYS-11', 'Vật lý 11', 3);

INSERT INTO class (id, term_id, course_id, instructor_id, room) VALUES
    (1, 2, 1, 1, 'A2-01'),
    (2, 2, 2, 2, NULL),
    (3, 1, 1, 1, 'A1-05');

INSERT INTO student (id, code, full_name, birth_date, cohort) VALUES
    (1, 'HS-0001', 'Trần Khánh Linh', '2009-03-14', '11A1'),
    (2, 'HS-0002', 'Võ Minh Khôi',    '2009-07-02', '11A1'),
    (3, 'HS-0003', 'Bùi Ngọc Hân',    '2009-11-23', '11A2');

INSERT INTO guardian (id, student_id, full_name, phone) VALUES
    (1, 1, 'Trần Văn Hùng', '0905123456'),
    (2, 2, 'Võ Thị Lan', NULL),
    (3, 3, 'Bùi Quốc Dũng', '0912987654');

-- Student 1 is also enrolled in the previous term (cross-term); student 3 withdrew mid-term.
INSERT INTO enrollment (id, class_id, student_id, enrolled_on, withdrawn_on) VALUES
    (1, 1, 1, '2026-09-07', NULL),
    (2, 1, 2, '2026-09-07', NULL),
    (3, 1, 3, '2026-09-07', '2026-10-30'),
    (4, 2, 1, '2026-09-07', NULL),
    (5, 2, 2, '2026-09-14', NULL),
    (6, 3, 1, '2026-01-05', NULL);

-- Three sessions per enrolment in the reported term, with one absence and one excused absence.
INSERT INTO attendance (id, enrollment_id, session_on, status) VALUES
    (1, 1, '2026-09-08', 'present'), (2, 1, '2026-09-15', 'present'), (3, 1, '2026-09-22', 'present'),
    (4, 2, '2026-09-08', 'present'), (5, 2, '2026-09-15', 'absent'),  (6, 2, '2026-09-22', 'present'),
    (7, 3, '2026-09-08', 'present'), (8, 3, '2026-09-15', 'excused'), (9, 3, '2026-09-22', 'absent'),
    (10, 4, '2026-09-09', 'present'), (11, 4, '2026-09-16', 'present'), (12, 4, '2026-09-23', 'present'),
    (13, 5, '2026-09-16', 'present'), (14, 5, '2026-09-23', 'present');

INSERT INTO assessment (id, class_id, name, weight) VALUES
    (1, 1, 'Giữa kỳ', '40.00'),
    (2, 1, 'Cuối kỳ', '60.00'),
    (3, 2, 'Bài luận', '100.00');

-- Grade 1 was corrected: the first record points at the record that supersedes it, so a report that
-- forgets to exclude superseded rows counts student 1 twice and gets the wrong average.
INSERT INTO grade (id, assessment_id, enrollment_id, score, recorded_at, superseded_by) VALUES
    (1, 1, 1, '6.50', '2026-10-05T03:00:00Z', 2),
    (2, 1, 1, '7.50', '2026-10-12T03:00:00Z', NULL),
    (3, 1, 2, '8.00', '2026-10-05T03:00:00Z', NULL),
    (4, 2, 1, '8.50', '2026-12-07T03:00:00Z', NULL),
    (5, 2, 2, '7.00', '2026-12-07T03:00:00Z', NULL),
    (6, 3, 1, '9.00', '2026-11-20T03:00:00Z', NULL);

INSERT INTO tuition_invoice (id, student_id, term_id, issued_on, total) VALUES
    (1, 1, 2, '2026-09-10', '12000000.00'),
    (2, 2, 2, '2026-09-10', '12000000.00'),
    (3, 3, 2, '2026-09-10', '12000000.00'),
    (4, 1, 1, '2026-01-10', '11000000.00');

-- Student 3 withdrew and received a credit; student 2 has paid part of the fee.
INSERT INTO adjustment (id, invoice_id, reason, amount) VALUES
    (1, 3, 'Hoàn phí do nghỉ học giữa kỳ', '-7000000.00');

INSERT INTO fee_payment (id, invoice_id, paid_on, amount) VALUES
    (1, 1, '2026-09-20', '12000000.00'),
    (2, 2, '2026-09-20', '5000000.00'),
    (3, 3, '2026-09-20', '5000000.00'),
    (4, 4, '2026-01-20', '11000000.00');
