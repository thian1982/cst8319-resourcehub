-- ============================================================
-- ResourceHub
-- explain-check.sql
-- Checks that the busiest queries use our indexes.
-- Run in phpMyAdmin (SQL tab) or the mysql client on a LOCAL copy.
-- Look at the "key" column: it should name an index, not NULL.
-- ============================================================

USE cst8319;

-- 1. Conflict check (ReservationRepository::hasConflict)
-- Expected key: idx_reservations_resource_status_time, Extra: Using index
EXPLAIN
SELECT 1
FROM reservations
WHERE resource_id = 1
  AND status = 'active'
  AND start_datetime < '2026-12-20 11:00:00'
  AND end_datetime > '2026-12-20 10:00:00'
LIMIT 1;

-- 2. My Reservations (ReservationRepository::findForUser)
-- Expected key: idx_reservations_user_time
EXPLAIN
SELECT r.reservation_id, res.name
FROM reservations r
JOIN resources res ON res.resource_id = r.resource_id
WHERE r.user_id = 1
ORDER BY r.start_datetime DESC, r.reservation_id DESC;

-- 3. Admin reservations, first page (ReservationRepository::findPageForAdmin)
-- Expected: reservations read by PRIMARY, about 20 rows, no "Using filesort".
-- Without STRAIGHT_JOIN MySQL started from resources and sorted every booking.
EXPLAIN
SELECT r.reservation_id, u.full_name, res.name
FROM reservations r
STRAIGHT_JOIN users u ON u.user_id = r.user_id
STRAIGHT_JOIN resources res ON res.resource_id = r.resource_id
ORDER BY r.reservation_id DESC
LIMIT 20 OFFSET 0;

-- 4. Maintenance list (MaintenanceRepository::findPage)
-- Expected key: idx_maintenance_started, about 20 rows
EXPLAIN
SELECT m.maintenance_note_id, r.name
FROM maintenance_notes m
STRAIGHT_JOIN resources r ON r.resource_id = m.resource_id
LEFT JOIN users u ON u.user_id = m.created_by_user_id
ORDER BY m.started_at DESC, m.maintenance_note_id DESC
LIMIT 20;

-- 5. Catalogue filtered by category (ResourceRepository::findCataloguePage)
-- Expected key: uq_categories_name for c. The text search (LIKE '%word%') cannot use
-- an index, which is fine for a few hundred resources.
EXPLAIN
SELECT r.resource_id, r.name
FROM resources r
JOIN categories c ON c.category_id = r.category_id
WHERE r.status <> 'inactive' AND c.name = 'Laptops'
ORDER BY c.name, r.name, r.resource_id
LIMIT 9;
