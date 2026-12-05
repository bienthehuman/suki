-- What each customer owes on unpaid, unvoided invoices, by days past due on the given Manila date.
-- Subtracting two dates gives whole days.
SELECT c.id AS customer_id,
       c.name AS customer_name,
       COUNT(*) AS invoices,
       SUM(CASE WHEN a.days_late <= 0 THEN a.amount ELSE 0 END) AS current_amount,
       SUM(CASE WHEN a.days_late BETWEEN 1 AND 30 THEN a.amount ELSE 0 END) AS days_1_30,
       SUM(CASE WHEN a.days_late BETWEEN 31 AND 60 THEN a.amount ELSE 0 END) AS days_31_60,
       SUM(CASE WHEN a.days_late BETWEEN 61 AND 90 THEN a.amount ELSE 0 END) AS days_61_90,
       SUM(CASE WHEN a.days_late > 90 THEN a.amount ELSE 0 END) AS over_90,
       SUM(a.amount) AS total
FROM (SELECT o.customer_id, i.amount, CAST(:as_of AS date) - i.due_date AS days_late
       FROM invoices i
       JOIN orders o ON o.id = i.order_id
       WHERE i.paid_at IS NULL AND i.voided_at IS NULL) a
JOIN customers c ON c.id = a.customer_id
GROUP BY c.id, c.name
ORDER BY c.id
