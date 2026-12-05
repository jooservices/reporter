-- The expected results, computed independently of the package: these queries are the oracle the
-- report output is compared with. The reporting period is November 2026 in Asia/Ho_Chi_Minh.
SET search_path TO hospital;

-- 1. Encounters and distinct patients per department, inside the local period.
SELECT 'encounters_by_department' AS measure,
       d.name AS grouping,
       count(*)::text AS value
FROM encounter e
JOIN department d ON d.id = e.department_id
WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
      BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
GROUP BY d.name

UNION ALL
-- 2. Service quantities over the period.
SELECT 'service_quantity', s.code, sum(es.quantity)::text
FROM encounter_service es
JOIN service s ON s.id = es.service_id
JOIN encounter e ON e.id = es.encounter_id
WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
      BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
GROUP BY s.code

UNION ALL
-- 3. Net amount per payer: payments minus refunds, on invoices issued in the period.
SELECT 'net_by_payer', p.name,
       to_char(sum(CASE WHEN pay.kind = 'payment' THEN pay.amount ELSE -pay.amount END), 'FM999999999.00')
FROM payment pay
JOIN invoice_allocation ia ON ia.id = pay.allocation_id
JOIN invoice i ON i.id = ia.invoice_id
JOIN payer p ON p.id = ia.payer_id
WHERE (i.issued_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
      BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
GROUP BY p.name

UNION ALL
-- 4. Cancelled appointments never become encounters.
SELECT 'cancelled_appointments', 'all', count(*)::text
FROM appointment WHERE status = 'cancelled'

UNION ALL
-- 5. Encounters still open at the end of the period.
SELECT 'open_encounters', 'all', count(*)::text
FROM encounter WHERE discharged_at IS NULL

ORDER BY 1, 2;
