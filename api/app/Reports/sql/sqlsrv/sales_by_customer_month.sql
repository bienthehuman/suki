-- Invoiced sales per customer and Manila month (UTC+8, no daylight saving). Void invoices are left out.
-- Style 126 is ISO 8601; its first seven characters are the month.
SELECT c.id AS customer_id,
       c.name AS customer_name,
       CONVERT(char(7), DATEADD(hour, 8, i.issued_at), 126) AS month,
       COUNT(*) AS invoices,
       SUM(i.amount) AS amount
FROM invoices i
JOIN orders o ON o.id = i.order_id
JOIN customers c ON c.id = o.customer_id
WHERE i.voided_at IS NULL
  AND i.issued_at >= CAST(:from AS datetime2)
  AND i.issued_at < CAST(:to AS datetime2)
GROUP BY c.id, c.name, CONVERT(char(7), DATEADD(hour, 8, i.issued_at), 126)
ORDER BY c.id, month
