-- Invoiced sales per customer and Manila month (UTC+8, no daylight saving). Void invoices are left out.
SELECT c.id AS customer_id,
       c.name AS customer_name,
       DATE_FORMAT(DATE_ADD(i.issued_at, INTERVAL 8 HOUR), '%Y-%m') AS month,
       COUNT(*) AS invoices,
       SUM(i.amount) AS amount
FROM invoices i
JOIN orders o ON o.id = i.order_id
JOIN customers c ON c.id = o.customer_id
WHERE i.voided_at IS NULL
  AND i.issued_at >= :from
  AND i.issued_at < :to
GROUP BY c.id, c.name, DATE_FORMAT(DATE_ADD(i.issued_at, INTERVAL 8 HOUR), '%Y-%m')
ORDER BY c.id, month
