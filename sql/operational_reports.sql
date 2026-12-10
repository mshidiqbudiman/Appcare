-- 1. Ticket totals by status.
SELECT status, COUNT(*) AS total FROM tickets GROUP BY status ORDER BY status;

-- 2. Ticket totals by priority.
SELECT priority, COUNT(*) AS total FROM tickets GROUP BY priority ORDER BY priority;

-- 3. Incidents by category, including categories with no tickets.
SELECT c.name, COUNT(t.id) AS total FROM categories c LEFT JOIN tickets t ON t.category_id = c.id GROUP BY c.id, c.name ORDER BY total DESC;

-- 4. Critical tickets awaiting resolution.
SELECT ticket_number, title, status, created_at FROM tickets WHERE priority = 'critical' AND status IN ('open', 'in_progress') ORDER BY created_at DESC;

-- 5. Support workload, including agents with no assigned tickets.
SELECT u.id, u.name, COUNT(t.id) AS assigned, COUNT(t.id) FILTER (WHERE t.status IN ('open', 'in_progress')) AS active FROM users u LEFT JOIN tickets t ON t.assigned_to = u.id WHERE u.role = 'support' GROUP BY u.id, u.name ORDER BY u.name;

-- 6. Mean hours from creation to resolution.
SELECT ROUND((AVG(EXTRACT(EPOCH FROM (resolved_at - created_at)) / 3600))::numeric, 2) AS average_resolution_hours FROM tickets WHERE resolved_at IS NOT NULL;

-- 7. Category ranking with ties sharing a rank.
WITH category_counts AS (SELECT c.id, c.name, COUNT(t.id) AS total FROM categories c LEFT JOIN tickets t ON t.category_id = c.id GROUP BY c.id, c.name) SELECT name, total, DENSE_RANK() OVER (ORDER BY total DESC) AS rank FROM category_counts ORDER BY rank, name;

-- 8. Daily incident creation trend.
SELECT created_at::date AS day, COUNT(*) AS total FROM tickets GROUP BY created_at::date ORDER BY day;

-- 9. Categories with recurring incidents (two or more tickets).
SELECT c.name, COUNT(t.id) AS occurrences FROM categories c JOIN tickets t ON t.category_id = c.id GROUP BY c.id, c.name HAVING COUNT(t.id) >= 2 ORDER BY occurrences DESC;

-- 10. Inspect the indexed status, priority, and category filter.
EXPLAIN ANALYZE SELECT id, ticket_number, title FROM tickets WHERE status = 'open' AND priority = 'critical' AND category_id = 1 ORDER BY created_at DESC LIMIT 20;
