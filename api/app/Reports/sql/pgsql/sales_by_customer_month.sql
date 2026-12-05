-- Invoiced sales per customer and Manila month (UTC+8, no daylight saving). Void invoices are left out.
SELECT c.id AS customer_id,
       c.name AS customer_name,
       to_char(i.issued_at + INTERVAL '8 hours', 'YYYY-MM') AS month,
       COUNT(*) AS invoices,
       SUM(i.amount) AS amount
FROM invoices i
JOIN orders o ON o.id = i.order_id
JOIN customers c ON c.id = o.customer_id
WHERE i.voided_at IS NULL
  AND i.issued_at >= CAST(:from AS timestamp)
  AND i.issued_at < CAST(:to AS timestamp)
GROUP BY c.id, c.name, to_char(i.issued_at + INTERVAL '8 hours', 'YYYY-MM')
ORDER BY c.id, month
