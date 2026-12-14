SMARTTRACK RFID SCANNER

This folder contains a dedicated RFID attendance-scanning interface only.
It intentionally has no main-application navigation or management menu.
The scanner connects to the SAME smarttrack_db database as the main application.

Run from:
http://localhost/SmartTrack_Complete/rfid-scanner/

Sign in using an active administrator account created in the main application.
The scanner page provides card scanning, employee scan feedback, recent scan
information, and a logout action. Employee, attendance, leave, settings, and
report management remain in the main application.

See the project-root README.txt for setup instructions and known limitations.

Recent interface updates:
- Uses the same SmartTrack colors, typography, card borders, and background style as the main application.
- Includes a live date and clock that refresh every second.
- Administrator login includes a show/hide password control.
- Logout confirmation is displayed in a centered in-page dialog instead of the browser confirmation popup.
- The scanner remains a dedicated scanner interface without main-app navigation.


UI UPDATE: The standalone RFID scanner uses a compact dark layout with a centered live date/time, admin identity, logo, logout, scan panel, recent scan panel, and footer. Password visibility controls use icon-only buttons. Confirmation dialogs use centered rounded buttons. Replace icons by editing SVG assets in the images/icons folders.
