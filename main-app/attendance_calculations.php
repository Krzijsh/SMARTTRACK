<?php
function attendanceEventTransitionError($lastEvent,$kind){
    $validKinds=['BREAK START','BREAK END','LUNCH START','LUNCH END'];
    if(!in_array($kind,$validKinds,true))return 'Invalid break or lunch event.';
    if($lastEvent==='BREAK START'){
        return $kind==='BREAK END'?null:'Record BREAK END before starting another attendance event.';
    }
    if($lastEvent==='LUNCH START'){
        return $kind==='LUNCH END'?null:'Record LUNCH END before starting another attendance event.';
    }
    if($kind==='BREAK END'&&$lastEvent!=='BREAK START')return 'Record BREAK START before BREAK END.';
    if($kind==='LUNCH END'&&$lastEvent!=='LUNCH START')return 'Record LUNCH START before LUNCH END.';
    if($lastEvent==='TIME OUT')return 'Attendance is already closed.';
    return null;
}

function attendanceCurrentStatus($record,$lastEvent=null){
    if(!$record)return 'NOT CLOCKED IN';
    if(!empty($record['time_out']))return 'CHECKED OUT';
    if(empty($record['time_in']))return $record['attendance_status']?:'NOT CLOCKED IN';
    if($lastEvent==='BREAK START')return 'ON BREAK';
    if($lastEvent==='LUNCH START')return 'ON LUNCH';
    return 'CLOCKED IN';
}

function attendanceDateTime($value){
    if(!$value)return null;
    try{
        return new DateTimeImmutable((string)$value,new DateTimeZone(date_default_timezone_get()));
    }catch(Throwable $e){
        return null;
    }
}

function calculateAttendanceDurations($record,$events=[],$asOf=null){
    $empty=['gross_minutes'=>0,'break_minutes'=>0,'lunch_minutes'=>0,'net_worked_minutes'=>0,'has_open_event'=>false];
    $start=attendanceDateTime($record['time_in']??null);
    if(!$start)return $empty;
    $end=attendanceDateTime($record['time_out']??null);
    if(!$end)$end=attendanceDateTime($asOf);
    if(!$end)return $empty;
    if($end<=$start)return $empty;

    $grossSeconds=$end->getTimestamp()-$start->getTimestamp();
    $seconds=['BREAK'=>0,'LUNCH'=>0];
    $openType=null;
    $openStart=null;
    usort($events,function($a,$b){
        $timeComparison=strcmp((string)($a['created_at']??''),(string)($b['created_at']??''));
        return $timeComparison!==0?$timeComparison:((int)($a['id']??0)<=>(int)($b['id']??0));
    });

    foreach($events as $event){
        $type=$event['event_type']??'';
        $at=attendanceDateTime($event['created_at']??null);
        if(!$at)continue;
        if($type==='BREAK START'||$type==='LUNCH START'){
            if($openType===null){$openType=$type==='BREAK START'?'BREAK':'LUNCH';$openStart=$at;}
            continue;
        }
        if(($type==='BREAK END'&&$openType==='BREAK')||($type==='LUNCH END'&&$openType==='LUNCH')){
            $intervalStart=$openStart<$start?$start:$openStart;
            $intervalEnd=$at>$end?$end:$at;
            if($intervalEnd>$intervalStart)$seconds[$openType]+=$intervalEnd->getTimestamp()-$intervalStart->getTimestamp();
            $openType=null;
            $openStart=null;
        }
    }

    $hasOpenEvent=$openType!==null;
    if($hasOpenEvent&&empty($record['time_out'])&&$openStart<$end){
        $intervalStart=$openStart<$start?$start:$openStart;
        if($end>$intervalStart)$seconds[$openType]+=$end->getTimestamp()-$intervalStart->getTimestamp();
    }
    $grossMinutes=intdiv($grossSeconds,60);
    $breakMinutes=intdiv($seconds['BREAK'],60);
    $lunchMinutes=intdiv($seconds['LUNCH'],60);
    return [
        'gross_minutes'=>$grossMinutes,
        'break_minutes'=>$breakMinutes,
        'lunch_minutes'=>$lunchMinutes,
        'net_worked_minutes'=>max(0,$grossMinutes-$breakMinutes-$lunchMinutes),
        'has_open_event'=>$hasOpenEvent
    ];
}

function formatAttendanceDuration($minutes){
    $minutes=max(0,(int)$minutes);
    $hours=intdiv($minutes,60);
    $remainder=$minutes%60;
    return $hours>0?$hours.'h '.sprintf('%02d',$remainder).'m':$remainder.'m';
}

function attendanceReportCalculationAsOf($record){
    if(!empty($record['time_out']))return null;
    $date=(string)($record['attendance_date']??'');
    $today=date('Y-m-d');
    $isToday=$date===$today;
    $isOpenOvernight=$date===date('Y-m-d',strtotime('-1 day'))
        &&!empty($record['scheduled_time_in'])
        &&!empty($record['scheduled_time_out'])
        &&strtotime($record['scheduled_time_out'])<=strtotime($record['scheduled_time_in']);
    return ($isToday||$isOpenOvernight)?date('Y-m-d H:i:s'):null;
}
?>
