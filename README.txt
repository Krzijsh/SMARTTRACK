EMPLOYER AND ADMIN WEBSITE : https://smarttrackkk.site.je/SmartTrack_Complete/main-app/dashboard.php?page=rfid

RFID-SCANNER WEBSITE: https://smarttrackkk.site.je/SmartTrack_Complete/rfid-scanner/


SMARTTRACK RFID EMPLOYEE ATTENDANCE SYSTEM
Organized project package

FOLDER STRUCTURE
SmartTrack_Complete/
|-- main-app/             Main PHP application (login, dashboard, employee/admin management,
|                         attendance records, leave requests, settings, reports)
|-- rfid-scanner/         Separate RFID scanning interface
|                         Uses the same MySQL database as main-app
|-- database/
|   |-- smarttrack_db.sql Fresh-install schema and demo data (DESTRUCTIVE)
|   |-- upgrade_existing.sql Base upgrade for older installations
|   |-- upgrade_attendance_completeness.sql Additive attendance/profile migration
|   |-- upgrade_profile_picture_blob.sql Add database-backed profile-picture storage
|-- documentation/
    |-- SYSTEM_AUDIT_AND_MISSING_PARTS.txt
    |-- SMARTTRACK_PROJECT_AUDIT.md

INSTALLATION (XAMPP)
1. Back up any existing smarttrack_db database before changing anything.
2. Extract the entire SmartTrack_Complete folder into C:\xampp\htdocs\
3. Start Apache and MySQL in XAMPP.
4. Open http://localhost/phpmyadmin/
5. For a NEW installation only, import:
   SmartTrack_Complete/database/smarttrack_db.sql
   WARNING: this script drops and recreates the SmartTrack tables. It deletes existing data.
6. For an EXISTING installation, back up the database and project first. Apply
   upgrade_existing.sql only if the database has not already been upgraded to its
   schema; it includes a legacy attendance-status normalization update. Then apply
   upgrade_attendance_completeness.sql to add emergency-contact and schedule-snapshot
   fields, followed by upgrade_profile_picture_blob.sql to add database-backed profile
   image storage. These additive migrations do not rewrite historical schedule values.
   Select the correct database in phpMyAdmin before importing each migration.
   Do not import smarttrack_db.sql into an existing database.
7. Both interfaces load shared database settings from database/connection_settings.php.
   Apache/PHP environment variables (SMARTTRACK_DB_HOST, SMARTTRACK_DB_PORT,
   SMARTTRACK_DB_NAME, SMARTTRACK_DB_USER, and SMARTTRACK_DB_PASSWORD) take precedence.
   If those variables are not set, requests on localhost use the local XAMPP defaults.
   Requests on a hosted domain use database/db-config.php when present.

   XAMPP uses the built-in local defaults (localhost, smarttrack_db, user root, blank
   password), so no extra configuration is needed unless your local MySQL settings differ.

   For InfinityFree, copy database/db-config.example.php to database/db-config.php,
   then set its password entry to your current database password. The other connection
   values are already filled in for this database. Upload db-config.php to the same
   database/ folder on InfinityFree. Its .htaccess denies direct web access to that file.

   Do not commit or share db-config.php. Change the password shared in chat in the
   hosting control panel before configuring the app. Each installation connects to the
   database configured for that server; this does not synchronize XAMPP with InfinityFree.
8. Main application:
   http://localhost/SmartTrack_Complete/main-app/
9. RFID scanner:
   http://localhost/SmartTrack_Complete/rfid-scanner/

FEATURES
- The responsive dashboard uses direct role-specific links for Dashboard, RFID Attendance,
  Attendance Records, Employees, Admin Accounts, Leave Management, Scheduling, and Reports.
  Account settings and logout remain separate; existing dashboard page routes are kept.
- Dashboard pages use horizontal tabs, modal forms, searchable/filterable/paginated tables,
  and report date filters with status totals. The existing routes and form actions remain.
- The project logo remains an image asset in main-app/images and is shown in the
  sidebar and login page. System logo uploads are not available.
- Profile pictures can be uploaded, replaced, or removed from My Account and by admins
  for employee/admin accounts. JPG, PNG, and WebP images up to 3 MB are stored in the
  shared database so they work across hosted and local app copies. Leave documents remain
  in the main-app/uploads/leave_docs folder.
- The account name and picture open My Account. Profiles include contact and account
  details. Employee accounts are created by administrators and can be assigned an active schedule.
- Attendance scans from both RFID interfaces use the same transaction-protected
  time-in/time-out logic, assigned shift, grace period, holiday/rest-day rules, and
  30-second duplicate-scan protection.
- New attendance rows retain the assigned schedule and time/grace snapshots. Existing
  attendance rows are intentionally left unlinked when historical schedule evidence
  is unavailable.
- Admins can enable Manual RFID Entry after confirming their password. Manual entries
  require a reason, expire after inactivity/configured duration, and record the acting
  administrator and source in the audit history.
- Employees can apply for date-range leave by leave type and attach required documents.
  Admin approval validates overlaps, updates attendance, and deducts available credits;
  insufficient balances follow the leave type's configured attendance policy.
- Admins can allocate leave credits, configure leave types, define schedules and shift
  templates, assign schedules to employees/departments by effective dates, and manage
  holidays. Historical attendance is not recalculated when settings change.
- Break and lunch start/end events are state-validated and included in calculated
  gross, break, lunch, and net worked durations. Time-out is rejected while a break
  or lunch interval is still open.
- Attendance records include schedule, source, status, event history, and calculated
  durations. Filtered CSV reports include attendance events; administrators can open
  a print-friendly report and use the browser's "Save as PDF" option.
- The dashboard attendance-status panel refreshes periodically while preserving the
  user's existing idle-session timeout.
- Employee profiles include emergency-contact name, relationship, and phone fields.

After upgrading an existing database, create and review schedules, assign them to staff,
set leave allocations/types, and configure holiday and attendance rules before relying
on the new policy calculations. New attendance fields are additive; historical schedule
values are not guessed or backfilled. Run upgrade_profile_picture_blob.sql on an existing
database before deploying the database-backed image code. Previously uploaded profile
images remain in the uploads folder; upload them again through My Account if the hosted
server does not have those files.

INITIAL ACCOUNT SETUP
Fresh installations contain no demo accounts. Open the login page and use
"Create the first administrator account" to create the initial trusted administrator.
All employee accounts must then be created from the Administrator's Employee Management page.

IMPORTANT SECURITY NOTES
- This is a development prototype, not a production-ready attendance system.
- Do not expose it to the public internet in its current state.
- Change/remove demo accounts and credentials before real deployment.
- Public employee registration is disabled. Restrict employee account creation to authorized administrators.
- Main-app forms and scanner requests use session CSRF tokens, and manual attendance
  and important settings are audited. Still configure HTTPS and hardened session
  cookies, login rate limits, backups, and deployment monitoring before production.
- Do not use the fresh-install SQL on a database containing records you need to keep.

RFID READER
The scanner interface supports USB keyboard-emulation readers that type a UID and
send Enter. Actual hardware integration depends on the reader model and configuration.

TIME AND ATTENDANCE
Assigned schedules drive time-in lateness, overnight time-outs, rest days, holidays,
and early time-out status. Break and lunch durations are calculated from paired event
records; overtime is not calculated because no approved overtime threshold or rounding
policy is configured. Admins can generate missing ABSENT/REST DAY/HOLIDAY records for
a completed date from Attendance Records. The CLI entry point can also be scheduled
after the latest overnight shift:

  C:\xampp\php\php.exe C:\xampp\htdocs\SmartTrack_Complete\main-app\reconcile_daily.php

It defaults to yesterday; an optional YYYY-MM-DD argument can be supplied. The entry
point is CLI-only, and reconciliation preserves existing scans and approved leave.

BACKUP AND RESTORE
- Before upgrades, export the smarttrack_db database in phpMyAdmin (or use mysqldump)
  and copy the project folder. Keep database dumps private because they contain records.
- To restore, restore the matching project backup and import the SQL dump into
  smarttrack_db. Verify the database name and credentials in the Apache/PHP environment.
- The distributable project ZIP does not include a live database dump or account records.

See documentation/SYSTEM_AUDIT_AND_MISSING_PARTS.txt for the detailed audit and
documentation/SMARTTRACK_PROJECT_AUDIT.md for the implementation checklist, test
results, and remaining limitations.


ICON IMAGE CUSTOMIZATION
Replace the sample icon assets in main-app/images/icons/ and rfid-scanner/images/icons/. Keep the filenames and SVG format to swap designs without editing PHP. See each icons/README.txt for the list and guidance. The interface uses a blue/navy theme with restrained red action accents.


UI UPDATE: The standalone RFID scanner uses a compact dark layout with a centered live date/time, admin identity, logo, logout, scan panel, recent scan panel, and footer. Password visibility controls use icon-only buttons. Confirmation dialogs use centered rounded buttons. Replace icons by editing SVG assets in the images/icons folders.
