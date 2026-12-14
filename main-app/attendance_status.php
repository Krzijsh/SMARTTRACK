<?php
require_once __DIR__.'/session_bootstrap.php';
startSecureSession();
$lastActivity=(int)($_SESSION['last_activity']??0);
require_once __DIR__.'/auth.php';
$_SESSION['last_activity']=$lastActivity?:time();
session_write_close();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$sql="SELECT e.id,e.employee_code,e.full_name,e.department,a.time_in,a.time_out,a.attendance_status,ev.event_type last_event,ev.created_at last_event_at FROM employees e LEFT JOIN attendance a ON a.id=(SELECT a2.id FROM attendance a2 WHERE a2.employee_id=e.id AND (a2.attendance_date=CURDATE() OR (a2.attendance_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY) AND a2.time_in IS NOT NULL AND a2.time_out IS NULL AND a2.scheduled_time_out<=a2.scheduled_time_in)) ORDER BY (a2.time_in IS NOT NULL AND a2.time_out IS NULL) DESC,(a2.attendance_date=CURDATE()) DESC,a2.id DESC LIMIT 1) LEFT JOIN attendance_events ev ON ev.id=(SELECT ev2.id FROM attendance_events ev2 WHERE ev2.attendance_id=a.id ORDER BY ev2.id DESC LIMIT 1)";
if($_SESSION['role']==='admin'){
    $records=rows($sql." WHERE e.status='active' ORDER BY e.full_name");
}else{
    $records=rows($sql." WHERE e.status='active' AND e.user_id=? ORDER BY e.full_name",[$_SESSION['user_id']]);
}

$statusRows=[];
foreach($records as $record){
    $statusRows[]=[
        'employee'=>$record['full_name'],
        'employee_code'=>$record['employee_code'],
        'department'=>$record['department'],
        'status'=>attendanceCurrentStatus($record,$record['last_event']),
        'time_in'=>$record['time_in']?fmt12($record['time_in']):'—',
        'updated_at'=>$record['last_event_at']?:null
    ];
}
echo json_encode(['server_time'=>date(DATE_ATOM),'records'=>$statusRows],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
?>
