-- Additive, repeatable migration for an installation that already ran upgrade_existing.sql.
-- Back up the database before applying. This migration does not rewrite existing attendance rows.
USE smarttrack_db;

ALTER TABLE employees ADD COLUMN IF NOT EXISTS emergency_contact_name VARCHAR(120) NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS emergency_contact_relationship VARCHAR(80) NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS emergency_contact_number VARCHAR(40) NULL;

ALTER TABLE attendance ADD COLUMN IF NOT EXISTS schedule_id INT NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS schedule_name_snapshot VARCHAR(100) NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS scheduled_time_in TIME NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS scheduled_time_out TIME NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS scheduled_grace_minutes SMALLINT UNSIGNED NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS scheduled_working_days VARCHAR(100) NULL;

SET @event_attendance_index_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA='smarttrack_db'
      AND TABLE_NAME='attendance_events'
      AND INDEX_NAME='idx_event_attendance_id'
);
SET @add_event_attendance_index = IF(@event_attendance_index_exists=0,
    'ALTER TABLE attendance_events ADD INDEX idx_event_attendance_id(attendance_id,id)',
    'SELECT 1');
PREPARE add_event_attendance_index_stmt FROM @add_event_attendance_index;
EXECUTE add_event_attendance_index_stmt;
DEALLOCATE PREPARE add_event_attendance_index_stmt;

SET @attendance_schedule_fk_exists = (
    SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA='smarttrack_db'
      AND TABLE_NAME='attendance'
      AND CONSTRAINT_NAME='fk_attendance_schedule'
);
SET @add_attendance_schedule_fk = IF(@attendance_schedule_fk_exists=0,
    'ALTER TABLE attendance ADD CONSTRAINT fk_attendance_schedule FOREIGN KEY(schedule_id) REFERENCES work_schedules(id) ON DELETE SET NULL',
    'SELECT 1');
PREPARE add_attendance_schedule_fk_stmt FROM @add_attendance_schedule_fk;
EXECUTE add_attendance_schedule_fk_stmt;
DEALLOCATE PREPARE add_attendance_schedule_fk_stmt;
