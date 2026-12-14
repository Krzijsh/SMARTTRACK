<?php
require_once __DIR__.'/../main-app/session_bootstrap.php';
startSecureSession('smarttrack_rfid_session');
require_once __DIR__.'/../main-app/db.php';

header('Content-Type: application/json; charset=utf-8');

function manualResponse($status, $message, $success = false, $result = null)
{
    http_response_code($status);
    echo json_encode($success ? [
        'success' => true,
        'message' => $result['message'],
        'attendance_status' => $result['attendance_status'],
        'employee' => $result['employee'],
        'time_in' => $result['time_in'],
        'time_out' => $result['time_out'],
        'late_status' => $result['late_status'],
        'schedule' => $result['schedule'],
        'scheduled_time_in' => $result['scheduled_time_in'],
        'scheduled_time_out' => $result['scheduled_time_out'],
    ] : [
        'success' => false,
        'message' => $message,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    manualResponse(405, 'Method not allowed.');
}

if (!isset($_SESSION['scanner_admin'])) {
    manualResponse(401, 'Admin login required.');
}

$adminId = (int)$_SESSION['scanner_admin'];
$adminQuery = $pdo->prepare("SELECT id, password_hash FROM users WHERE id=? AND role='admin' AND status='active' LIMIT 1");
$adminQuery->execute([$adminId]);
$admin = $adminQuery->fetch();
if (!$admin) {
    $_SESSION = [];
    session_destroy();
    manualResponse(401, 'Admin login required.');
}

$lastActivity = (int)($_SESSION['scanner_last_activity'] ?? time());
if (time() - $lastActivity > 1800) {
    $_SESSION = [];
    session_destroy();
    manualResponse(401, 'Session expired. Log in again.');
}
$_SESSION['scanner_last_activity'] = time();

if (empty($_SESSION['scanner_csrf_token']) || !hash_equals($_SESSION['scanner_csrf_token'], (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    manualResponse(403, 'Request token expired. Refresh the scanner and try again.');
}

$lockUntil = (int)($_SESSION['scanner_manual_lock_until'] ?? 0);
if ($lockUntil > time()) {
    manualResponse(429, 'Too many incorrect password attempts. Try again later.');
}

$password = (string)($_POST['password'] ?? '');
if (!password_verify($password, $admin['password_hash'])) {
    $_SESSION['scanner_manual_password_failures'] = (int)($_SESSION['scanner_manual_password_failures'] ?? 0) + 1;
    if ($_SESSION['scanner_manual_password_failures'] >= 5) {
        $_SESSION['scanner_manual_lock_until'] = time() + 15 * 60;
        manualResponse(429, 'Too many incorrect password attempts. Try again later.');
    }
    manualResponse(403, 'Administrator password is incorrect.');
}
unset($_SESSION['scanner_manual_password_failures'], $_SESSION['scanner_manual_lock_until']);

$uid = trim((string)($_POST['rfid_uid'] ?? ''));
$reason = trim((string)($_POST['reason'] ?? ''));
if ($uid === '' || strlen($uid) > 100 || preg_match('/[\x00-\x1F\x7F]/', $uid)) {
    manualResponse(400, 'Enter a valid RFID UID.');
}
if ($reason === '' || strlen($reason) > 250) {
    manualResponse(400, 'A reason is required and must be 250 characters or fewer.');
}

try {
    $result = processAttendance($uid, 'manual', $adminId, $reason);
    manualResponse(200, '', true, $result);
} catch (Throwable $e) {
    $status = $e->getMessage() === 'CARD NOT REGISTERED'
        ? 404
        : (in_array($e->getMessage(), [
            'DUPLICATE SCAN IGNORED',
            'An open attendance record from an earlier day needs administrator review.',
        ], true) ? 409 : 500);
    manualResponse($status, attendanceErrorMessage($e));
}
