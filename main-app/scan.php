<?php
require 'auth.php';
header('Content-Type: application/json; charset=utf-8');
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'ACCESS DENIED']);
    exit;
}
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'REQUEST TOKEN EXPIRED']);
    exit;
}
try {
    $result = processAttendance(trim($_POST['card_number'] ?? ''), 'physical', (int) $_SESSION['user_id']);
    echo json_encode(['success' => true, 'message' => $result['message'], 'attendance_status' => $result['attendance_status'], 'employee' => $result['employee'], 'time_in' => $result['time_in'], 'time_out' => $result['time_out'], 'late_status' => $result['late_status'], 'schedule' => $result['schedule'], 'scheduled_time_in' => $result['scheduled_time_in'], 'scheduled_time_out' => $result['scheduled_time_out']]);
} catch (Throwable $e) {
    http_response_code($e->getMessage() === 'CARD NOT REGISTERED' ? 404 : (in_array($e->getMessage(), ['DUPLICATE SCAN IGNORED', 'An open attendance record from an earlier day needs administrator review.'], true) ? 409 : 500));
    echo json_encode(['success' => false, 'message' => attendanceErrorMessage($e)]);
}
?>