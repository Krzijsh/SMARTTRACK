-- Back up smarttrack_db before importing this additive upgrade.
USE smarttrack_db;

CREATE TABLE IF NOT EXISTS system_settings(setting_key VARCHAR(60) PRIMARY KEY,setting_value VARCHAR(120) NOT NULL) ENGINE=InnoDB;
INSERT INTO system_settings(setting_key,setting_value) VALUES('time_in','08:00'),('time_out','17:00'),('late_grace_minutes','10'),('break_minutes','15'),('lunch_minutes','60'),('work_days','Monday-Friday'),('manual_entry_minutes','10') ON DUPLICATE KEY UPDATE setting_value=setting_value;

ALTER TABLE users ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(255) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS first_name VARCHAR(80) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS middle_name VARCHAR(80) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_name VARCHAR(80) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS date_of_birth DATE NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS contact_number VARCHAR(40) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_address VARCHAR(254) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS physical_address VARCHAR(500) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS late_status ENUM('On Time','Late') NOT NULL DEFAULT 'On Time';
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS attendance_status ENUM('PRESENT','LATE','ABSENT','ON LEAVE','HALF DAY','REST DAY','HOLIDAY','UNDERTIME') NOT NULL DEFAULT 'PRESENT';
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS time_in_source ENUM('physical','manual','admin') NOT NULL DEFAULT 'physical';
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS time_out_source ENUM('physical','manual','admin') NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS time_in_admin_id INT NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS time_out_admin_id INT NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active';
ALTER TABLE employees ADD COLUMN IF NOT EXISTS position VARCHAR(100) NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS employment_type VARCHAR(60) NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS date_hired DATE NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active';

CREATE TABLE IF NOT EXISTS leave_types(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(80) NOT NULL UNIQUE,deduct_credits TINYINT(1) NOT NULL DEFAULT 1,requires_document TINYINT(1) NOT NULL DEFAULT 0,insufficient_status ENUM('ABSENT','ON LEAVE') NOT NULL DEFAULT 'ABSENT',active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB;
INSERT INTO leave_types(name,deduct_credits,requires_document,insufficient_status) VALUES('Sick Leave',1,0,'ABSENT'),('Vacation Leave',1,0,'ABSENT'),('Emergency Leave',1,0,'ABSENT'),('Personal Leave',1,0,'ABSENT'),('Unpaid Leave',0,0,'ABSENT'),('Other Leave',1,0,'ABSENT') ON DUPLICATE KEY UPDATE name=VALUES(name);
CREATE TABLE IF NOT EXISTS leave_requests(id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,leave_date DATE NOT NULL,reason VARCHAR(250) NOT NULL,status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_leave_employee_upgrade FOREIGN KEY(employee_id) REFERENCES employees(id) ON DELETE CASCADE) ENGINE=InnoDB;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS leave_end_date DATE NULL;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS leave_type_id INT NULL;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS requested_days DECIMAL(6,2) NOT NULL DEFAULT 1;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS support_document VARCHAR(255) NULL;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS rejection_reason VARCHAR(250) NULL;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS approved_by INT NULL;
ALTER TABLE leave_requests ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL;
ALTER TABLE leave_requests MODIFY status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending';
UPDATE leave_requests SET leave_end_date=leave_date WHERE leave_end_date IS NULL;

CREATE TABLE IF NOT EXISTS employee_leave_credits(employee_id INT PRIMARY KEY,allocated DECIMAL(7,2) NOT NULL DEFAULT 0,used DECIMAL(7,2) NOT NULL DEFAULT 0,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,CONSTRAINT fk_credit_employee FOREIGN KEY(employee_id) REFERENCES employees(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS leave_credit_transactions(id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,leave_request_id INT NULL,created_by INT NULL,amount DECIMAL(7,2) NOT NULL,note VARCHAR(250) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_credit_tx_employee FOREIGN KEY(employee_id) REFERENCES employees(id) ON DELETE CASCADE,CONSTRAINT fk_credit_tx_leave FOREIGN KEY(leave_request_id) REFERENCES leave_requests(id) ON DELETE SET NULL,CONSTRAINT fk_credit_tx_user FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,INDEX idx_credit_tx_employee(employee_id,created_at)) ENGINE=InnoDB;
INSERT IGNORE INTO employee_leave_credits(employee_id) SELECT id FROM employees;

CREATE TABLE IF NOT EXISTS work_schedules(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL UNIQUE,shift_type ENUM('Morning','Afternoon','Night','Regular','Custom') NOT NULL DEFAULT 'Regular',time_in TIME NOT NULL,time_out TIME NOT NULL,break_start TIME NULL,break_end TIME NULL,grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10,working_days VARCHAR(100) NOT NULL DEFAULT 'Monday-Friday',effective_start DATE NULL,effective_end DATE NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS schedule_assignments(id INT AUTO_INCREMENT PRIMARY KEY,schedule_id INT NOT NULL,employee_id INT NULL,department VARCHAR(100) NULL,effective_from DATE NOT NULL,effective_to DATE NULL,created_by INT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_assignment_schedule FOREIGN KEY(schedule_id) REFERENCES work_schedules(id) ON DELETE CASCADE,CONSTRAINT fk_assignment_employee FOREIGN KEY(employee_id) REFERENCES employees(id) ON DELETE CASCADE,CONSTRAINT fk_assignment_user FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,INDEX idx_assignment_employee(employee_id,effective_from,effective_to),INDEX idx_assignment_department(department,effective_from,effective_to)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS schedule_change_history(id INT AUTO_INCREMENT PRIMARY KEY,schedule_id INT NULL,schedule_name VARCHAR(100) NOT NULL,changed_by INT NULL,old_values TEXT NULL,new_values TEXT NOT NULL,changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_schedule_history_user FOREIGN KEY(changed_by) REFERENCES users(id) ON DELETE SET NULL,INDEX idx_schedule_history(schedule_id,changed_at)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS holidays(id INT AUTO_INCREMENT PRIMARY KEY,holiday_date DATE NOT NULL UNIQUE,name VARCHAR(120) NOT NULL,created_by INT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_holiday_user FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS attendance_events(id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,attendance_id INT NULL,event_type ENUM('TIME IN','TIME OUT') NOT NULL,source ENUM('physical','manual','admin') NOT NULL,admin_id INT NULL,reason VARCHAR(250) NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_event_employee FOREIGN KEY(employee_id) REFERENCES employees(id) ON DELETE CASCADE,CONSTRAINT fk_event_attendance FOREIGN KEY(attendance_id) REFERENCES attendance(id) ON DELETE SET NULL,CONSTRAINT fk_event_admin FOREIGN KEY(admin_id) REFERENCES users(id) ON DELETE SET NULL,INDEX idx_event_employee_time(employee_id,created_at)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,action VARCHAR(80) NOT NULL,details VARCHAR(500) NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_audit_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,INDEX idx_audit_time(created_at)) ENGINE=InnoDB;

INSERT INTO work_schedules(name,shift_type,time_in,time_out,grace_minutes,working_days)
VALUES('Regular Office Shift','Regular','08:00','17:00',10,'Monday-Friday')
ON DUPLICATE KEY UPDATE name=VALUES(name);
UPDATE attendance SET attendance_status='LATE' WHERE late_status='Late' AND attendance_status='PRESENT';

-- Versioned P0 attendance constraint: run only after the duplicate check above/backups.
-- Existing duplicate rows must be reconciled before this constraint is added.
SET @duplicate_count = (
    SELECT COUNT(*) FROM (
        SELECT employee_id, attendance_date
        FROM attendance
        GROUP BY employee_id, attendance_date
        HAVING COUNT(*) > 1
    ) duplicate_attendance
);
SET @attendance_unique_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA='smarttrack_db'
      AND TABLE_NAME='attendance'
      AND INDEX_NAME='uq_attendance_employee_date'
);
SET @add_attendance_unique = IF(@duplicate_count=0 AND @attendance_unique_exists=0,
    'ALTER TABLE attendance ADD UNIQUE INDEX uq_attendance_employee_date(employee_id, attendance_date)',
    'SELECT 1');
PREPARE add_attendance_unique_stmt FROM @add_attendance_unique;
EXECUTE add_attendance_unique_stmt;
DEALLOCATE PREPARE add_attendance_unique_stmt;

-- Additive break/lunch event and attendance correction support.
ALTER TABLE attendance_events MODIFY event_type ENUM('TIME IN','TIME OUT','BREAK START','BREAK END','LUNCH START','LUNCH END') NOT NULL;
CREATE TABLE IF NOT EXISTS attendance_corrections(id INT AUTO_INCREMENT PRIMARY KEY,attendance_id INT NOT NULL,employee_id INT NOT NULL,requested_by INT NULL,reviewed_by INT NULL,original_time_in DATETIME NULL,original_time_out DATETIME NULL,original_status VARCHAR(30) NOT NULL,requested_time_in DATETIME NULL,requested_time_out DATETIME NULL,requested_status VARCHAR(30) NOT NULL,reason VARCHAR(250) NOT NULL,rejection_reason VARCHAR(250) NULL,status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP NULL,CONSTRAINT fk_correction_attendance FOREIGN KEY(attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,CONSTRAINT fk_correction_employee FOREIGN KEY(employee_id) REFERENCES employees(id) ON DELETE CASCADE,CONSTRAINT fk_correction_requester FOREIGN KEY(requested_by) REFERENCES users(id) ON DELETE SET NULL,CONSTRAINT fk_correction_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE SET NULL,INDEX idx_correction_status(status,created_at)) ENGINE=InnoDB;
