<?php
require 'auth.php';
adminOnly();
require_once __DIR__.'/reporting.php';

function csvCell($value){
    $value=(string)$value;
    if($value!==''&&preg_match('/^[\x00-\x20]*[=+\-@]/',$value))$value="'".$value;
    return $value;
}

$filters=attendanceReportFilters($_GET);
$report=attendanceReportData($filters);
$rows=$report['records'];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="smarttrack-attendance-'.$filters['from'].'-to-'.$filters['to'].'.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
$out=fopen('php://output','w');
fprintf($out,"\xEF\xBB\xBF");
fputcsv($out,['Employee ID','Employee Name','Department','Date','Assigned Schedule','Scheduled Time In','Scheduled Time Out','Time In','Time Out','Gross Duration','Break Duration','Lunch Duration','Net Worked Duration','Late Status','Attendance Status','Time In Source','Time Out Source','Event History'],',','"','');
foreach($rows as $row){
    $events=$report['events'][(int)$row['attendance_id']]??[];
    $duration=attendanceReportDuration($row,$events);
    fputcsv($out,[
        csvCell($row['employee_code']),
        csvCell($row['full_name']),
        csvCell($row['department']),
        csvCell($row['attendance_date']),
        csvCell($row['schedule_name_snapshot']?:'Not recorded'),
        csvCell($row['scheduled_time_in']?fmt12($row['scheduled_time_in']):''),
        csvCell($row['scheduled_time_out']?fmt12($row['scheduled_time_out']):''),
        csvCell($row['time_in']?fmt12($row['time_in']):''),
        csvCell($row['time_out']?fmt12($row['time_out']):''),
        csvCell(formatAttendanceDuration($duration['gross_minutes'])),
        csvCell(formatAttendanceDuration($duration['break_minutes'])),
        csvCell(formatAttendanceDuration($duration['lunch_minutes'])),
        csvCell(formatAttendanceDuration($duration['net_worked_minutes'])),
        csvCell($row['late_status']),
        csvCell($row['attendance_status']),
        csvCell($row['time_in_source']),
        csvCell($row['time_out_source']??''),
        csvCell(attendanceEventHistoryText($events))
    ],',','"','');
}
fclose($out);
?>
