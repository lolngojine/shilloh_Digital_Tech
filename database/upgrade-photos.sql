-- Run once on a site that was installed before profile photos were added.
-- New sites do not need it.

ALTER TABLE users ADD COLUMN photo VARCHAR(40) NULL AFTER course;
