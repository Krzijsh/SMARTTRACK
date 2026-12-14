SMARTTRACK MAIN APPLICATION

This folder contains the main employee attendance management application.

Run from:
http://localhost/SmartTrack_Complete/main-app/

Database SQL is centralized in ../database/
- smarttrack_db.sql: fresh installation (DROPS and recreates existing tables; destructive)
- upgrade_existing.sql: additive upgrade for an existing installation

See the project-root README.txt before installation.

Recent interface updates:
- The dashboard sidebar uses direct role-appropriate links without collapsible groups.
  RFID Attendance and Attendance Records are separate; account settings and logout
  remain separate from operational pages.
- The sidebar collapses behind a menu control on mobile; existing dashboard page URLs
  remain unchanged, and employee sessions cannot open administrator pages.
- Page headings and help text clarify each workflow. Management forms open in centered
  dialogs, related content is grouped into horizontal tabs, and lists include search,
  filters, and pagination.
- Attendance reports can be filtered by date range and show status totals; the dashboard
  includes a short recent-attendance list.
- Attendance rules are managed under RFID Attendance, and Manual Attendance is linked
  directly below its scanner card. Leave requests, credits, and types share tabs within
  Leave Management; legacy page URLs select their matching tab.
- The project logo remains an image asset in this folder's images/ directory and is
  displayed in the sidebar and login page.
- Main-app login includes a show/hide password control.
- The RFID Attendance page includes a live date and clock that refresh every second.
- Logout confirmation is displayed in a centered in-page dialog instead of the browser confirmation popup.
- Employee and administrator profile pictures are stored in the shared database, so they
  display across hosted and local app copies without synchronizing image files. Leave
  supporting documents remain in uploads/leave_docs.
- Existing databases must run database/upgrade_profile_picture_blob.sql before deploying
  the database-backed profile-picture update. Existing filesystem-only photos must be
  uploaded again if their files are missing from the server.
- Account access opens from the profile image/name. Profiles show login status and dates,
  while employee records can store contact details, job information, and an effective-date
  schedule assignment. Existing account and attendance routes are preserved.
- Apply ../database/upgrade_existing.sql to add profile metadata and last-login tracking
  when upgrading an existing database.
- Admin tools include manual RFID entry, leave credit/type administration, schedule
  assignments, attendance rules, and holiday management.
- Both physical RFID scan endpoints call the same attendance transaction handler.
- Apply ../database/upgrade_existing.sql to an existing database before using these pages.
