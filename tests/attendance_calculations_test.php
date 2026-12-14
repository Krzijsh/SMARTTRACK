<?php
require_once __DIR__.'/../main-app/attendance_calculations.php';
date_default_timezone_set('Asia/Manila');

function assertSameValue($expected,$actual,$message){
    if($expected!==$actual){
        fwrite(STDERR,$message.' Expected '.var_export($expected,true).', received '.var_export($actual,true).".\n");
        exit(1);
    }
}

$regular=calculateAttendanceDurations(
    ['time_in'=>'2026-12-10 08:00:00','time_out'=>'2026-12-10 17:00:00'],
    [
        ['id'=>1,'event_type'=>'TIME IN','created_at'=>'2026-12-10 08:00:00'],
        ['id'=>2,'event_type'=>'BREAK START','created_at'=>'2026-12-10 10:00:00'],
        ['id'=>3,'event_type'=>'BREAK END','created_at'=>'2026-12-10 10:15:00'],
        ['id'=>4,'event_type'=>'LUNCH START','created_at'=>'2026-12-10 12:00:00'],
        ['id'=>5,'event_type'=>'LUNCH END','created_at'=>'2026-12-10 13:00:00'],
        ['id'=>6,'event_type'=>'TIME OUT','created_at'=>'2026-12-10 17:00:00']
    ]
);
assertSameValue(540,$regular['gross_minutes'],'Regular-shift gross time.');
assertSameValue(15,$regular['break_minutes'],'Regular-shift break time.');
assertSameValue(60,$regular['lunch_minutes'],'Regular-shift lunch time.');
assertSameValue(465,$regular['net_worked_minutes'],'Regular-shift net time.');

$overnight=calculateAttendanceDurations(
    ['time_in'=>'2026-12-10 22:00:00','time_out'=>'2026-12-11 06:00:00'],
    [
        ['id'=>1,'event_type'=>'BREAK START','created_at'=>'2026-12-11 01:00:00'],
        ['id'=>2,'event_type'=>'BREAK END','created_at'=>'2026-12-11 01:15:00']
    ]
);
assertSameValue(480,$overnight['gross_minutes'],'Overnight gross time.');
assertSameValue(465,$overnight['net_worked_minutes'],'Overnight net time.');

$active=calculateAttendanceDurations(
    ['time_in'=>'2026-12-10 08:00:00','time_out'=>null],
    [['id'=>1,'event_type'=>'BREAK START','created_at'=>'2026-12-10 10:00:00']],
    '2026-12-10 10:15:00'
);
assertSameValue(135,$active['gross_minutes'],'Open shift gross time.');
assertSameValue(15,$active['break_minutes'],'Open break duration.');
assertSameValue(120,$active['net_worked_minutes'],'Open shift net time.');
assertSameValue(true,$active['has_open_event'],'Open break state.');

$unmatched=calculateAttendanceDurations(
    ['time_in'=>'2026-12-10 08:00:00','time_out'=>'2026-12-10 17:00:00'],
    [['id'=>1,'event_type'=>'LUNCH START','created_at'=>'2026-12-10 12:00:00']]
);
assertSameValue(0,$unmatched['lunch_minutes'],'Unclosed lunch on a completed shift is not deducted.');
assertSameValue(true,$unmatched['has_open_event'],'Unclosed lunch is flagged.');

$invalid=calculateAttendanceDurations(['time_in'=>'2026-12-10 17:00:00','time_out'=>'2026-12-10 08:00:00']);
assertSameValue(0,$invalid['gross_minutes'],'Invalid time range.');
assertSameValue(null,attendanceEventTransitionError('BREAK START','BREAK END'),'Matching break end transition.');
assertSameValue('Record BREAK START before BREAK END.',attendanceEventTransitionError('TIME IN','BREAK END'),'Unmatched break end transition.');
assertSameValue('Record BREAK END before starting another attendance event.',attendanceEventTransitionError('BREAK START','LUNCH START'),'Overlapping break transition.');
assertSameValue('Attendance is already closed.',attendanceEventTransitionError('TIME OUT','LUNCH START'),'Closed attendance transition.');

echo "Attendance calculation tests passed.\n";
?>
