-- Run once on a database that was created before December 3, 2026.
-- schema.sql already has this index for new installs.
USE cst8319;

ALTER TABLE maintenance_notes
    ADD KEY idx_maintenance_started (started_at);
