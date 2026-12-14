<?php
function attendanceReportFilters($query){
    $validDate=function($value,$fallback){
        if(!is_string($value))return $fallback;
        $date=DateTime::createFromFormat('!Y-m-d',$value);
        return $date&&$date->format('Y-m-d')===$value?$value:$fallback;
    };
    $from=$validDate($query['from']??null,date('Y-m-01'));
    $to=$validDate($query['to']??null,date('Y-m-d'));
    if($to<$from)$to=$from;
    $department=is_string($query['department']??null)?trim($query['department']):'';
    if(strlen($department)>100)$department='';
    $employeeId=filter_var($query['employee_id']??0,FILTER_VALIDATE_INT);
    return ['from'=>$from,'to'=>$to,'department'=>$department,'employee_id'=>$employeeId&&$employeeId>0?$employeeId:0];
}

function attendanceReportData($filters){
    $where='a.attendance_date BETWEEN ? AND ?';
    $args=[$filters['from'],$filters['to']];
    if($filters['department']!==''){$where.=' AND e.department=?';$args[]=$filters['department'];}
    if($filters['employee_id']>0){$where.=' AND e.id=?';$args[]=$filters['employee_id'];}
    $records=rows("SELECT a.id attendance_id,e.employee_code,e.full_name,e.department,a.attendance_date,a.time_in,a.time_out,a.late_status,a.attendance_status,a.time_in_source,a.time_out_source,a.schedule_id,a.schedule_name_snapshot,a.scheduled_time_in,a.scheduled_time_out,a.scheduled_grace_minutes,a.scheduled_working_days FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE $where ORDER BY a.attendance_date DESC,e.full_name,e.id",$args);
    if(!$records)return ['records'=>[],'events'=>[]];
    $ids=array_map(function($record){return (int)$record['attendance_id'];},$records);
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $eventRows=rows("SELECT ev.id,ev.attendance_id,ev.event_type,ev.source,ev.admin_id,ev.reason,ev.created_at,u.full_name admin_name FROM attendance_events ev LEFT JOIN users u ON u.id=ev.admin_id WHERE ev.attendance_id IN ($placeholders) ORDER BY ev.attendance_id,ev.created_at,ev.id",$ids);
    $events=[];
    foreach($eventRows as $event)$events[(int)$event['attendance_id']][]=$event;
    return ['records'=>$records,'events'=>$events];
}

function attendanceEventHistoryText($events){
    $items=[];
    foreach($events as $event){
        $entry=date('M j g:i A',strtotime($event['created_at'])).' '.$event['event_type'].' ['.$event['source'].']';
        if(!empty($event['admin_name']))$entry.=' by '.$event['admin_name'];
        if(!empty($event['reason']))$entry.=' - '.$event['reason'];
        $items[]=$entry;
    }
    return implode(' | ',$items);
}

function attendanceReportDuration($record,$events=[]){
    return calculateAttendanceDurations($record,$events,attendanceReportCalculationAsOf($record));
}
?>
