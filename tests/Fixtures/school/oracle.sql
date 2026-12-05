-- The expected results for the reported term, computed independently of the package.
SET search_path TO school;

-- 1. Active enrolments per course in the reported term: a withdrawal is not active.
SELECT 'active_enrollments' AS measure, c.code AS grouping, count(*)::text AS value
FROM enrollment e
JOIN class cl ON cl.id = e.class_id
JOIN course c ON c.id = cl.course_id
WHERE cl.term_id = 2 AND e.withdrawn_on IS NULL
GROUP BY c.code

UNION ALL
-- 2. Attendance in the reported term: sessions recorded and sessions attended.
SELECT 'attendance_denominator', 'all', count(*)::text
FROM attendance a
JOIN enrollment e ON e.id = a.enrollment_id
JOIN class cl ON cl.id = e.class_id
WHERE cl.term_id = 2

UNION ALL
SELECT 'attendance_present', 'all', count(*)::text
FROM attendance a
JOIN enrollment e ON e.id = a.enrollment_id
JOIN class cl ON cl.id = e.class_id
WHERE cl.term_id = 2 AND a.status = 'present'

UNION ALL
-- 3. Grade average per course, counting only the grade that was not superseded.
SELECT 'grade_average', c.code, to_char(round(avg(g.score), 2), 'FM999990.00')
FROM grade g
JOIN assessment a ON a.id = g.assessment_id
JOIN class cl ON cl.id = a.class_id
JOIN course c ON c.id = cl.course_id
WHERE cl.term_id = 2 AND g.superseded_by IS NULL
GROUP BY c.code

UNION ALL
-- 4. Billed and paid for the reported term, with adjustments applied.
SELECT 'net_billed', 'all',
       to_char(sum(i.total) + coalesce((SELECT sum(adj.amount) FROM adjustment adj
           JOIN tuition_invoice ti ON ti.id = adj.invoice_id WHERE ti.term_id = 2), 0), 'FM999999999.00')
FROM tuition_invoice i WHERE i.term_id = 2

UNION ALL
SELECT 'paid', 'all', to_char(sum(p.amount), 'FM999999999.00')
FROM fee_payment p
JOIN tuition_invoice i ON i.id = p.invoice_id
WHERE i.term_id = 2

UNION ALL
-- 5. Students carrying an enrolment in both terms.
SELECT 'cross_term_students', 'all', count(*)::text
FROM (
    SELECT e.student_id
    FROM enrollment e JOIN class cl ON cl.id = e.class_id
    GROUP BY e.student_id
    HAVING count(DISTINCT cl.term_id) > 1
) AS both_terms

ORDER BY 1, 2;
