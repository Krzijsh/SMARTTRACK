<?php
session_name('smarttrack_rfid_session');
require_once __DIR__ . '/../main-app/session_bootstrap.php';
startSecureSession('smarttrack_rfid_session');
require_once '../main-app/db.php';
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['scanner_admin'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'ADMIN LOGIN REQUIRED']);
    exit;
}
if (empty($_SESSION['scanner_csrf_token']) || !hash_equals($_SESSION['scanner_csrf_token'], (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'REQUEST TOKEN EXPIRED']);
    exit;
}
$s = $pdo->prepare("SELECT id,full_name FROM users WHERE id=? AND role='admin' AND status='active'");
$s->execute([$_SESSION['scanner_admin']]);
$admin = $s->fetch();
if (!$admin) {
    $_SESSION = [];
    session_destroy();
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'ADMIN LOGIN REQUIRED']);
    exit;
}
if (empty($_SESSION['scanner_last_activity']))
    $_SESSION['scanner_last_activity'] = time();
if ((time() - (int) $_SESSION['scanner_last_activity']) > 1800) {
    $_SESSION = [];
    session_destroy();
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'SESSION EXPIRED']);
    exit;
}
$_SESSION['scanner_last_activity'] = time();
try {
    $result = processAttendance(trim($_POST['card'] ?? ''), 'physical', (int) $admin['id']);
    echo json_encode(['success' => true, 'message' => $result['message'], 'attendance_status' => $result['attendance_status'], 'employee' => $result['employee'], 'time_in' => $result['time_in'], 'time_out' => $result['time_out'], 'late_status' => $result['late_status'], 'schedule' => $result['schedule'], 'scheduled_time_in' => $result['scheduled_time_in'], 'scheduled_time_out' => $result['scheduled_time_out']]);
} catch (Throwable $e) {
    http_response_code($e->getMessage() === 'CARD NOT REGISTERED' ? 404 : (in_array($e->getMessage(), ['DUPLICATE SCAN IGNORED', 'An open attendance record from an earlier day needs administrator review.'], true) ? 409 : 500));
    echo json_encode(['success' => false, 'message' => attendanceErrorMessage($e)]);
}
?>