<?php
$timezoneName=getenv('SMARTTRACK_TIMEZONE')?:'Asia/Manila';
$applicationTimezone=new DateTimeZone($timezoneName);
date_default_timezone_set($timezoneName);
$dbConfig=require __DIR__.'/../database/connection_settings.php';
$host=$dbConfig['host'];
$dbname=$dbConfig['name'];
$dbuser=$dbConfig['user'];
$dbpass=$dbConfig['password'];
$dbPortValue=$dbConfig['port'];
$dbPort=$dbPortValue===false||$dbPortValue===''?3306:filter_var($dbPortValue,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
if($dbPort===false){error_log('SmartTrack database port must be an integer from 1 to 65535.');http_response_code(500);exit('Database connection failed. Check the database port environment setting.');}
try{
    $pdo=new PDO("mysql:host=$host;port=$dbPort;dbname=$dbname;charset=utf8mb4",$dbuser,$dbpass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('SET time_zone='.$pdo->quote((new DateTimeImmutable('now',$applicationTimezone))->format('P')));
}catch(PDOException $e){error_log('SmartTrack database connection failed: '.$e->getMessage());http_response_code(500);exit('Database connection failed. Check the database settings and environment configuration.');}
require_once __DIR__.'/attendance_calculations.php';
function setting($key,$default=''){global $pdo;$s=$pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=?');$s->execute([$key]);$v=$s->fetchColumn();return $v===false?$default:$v;}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function siteLogoPath(){
    $files=glob(__DIR__.'/images/site-logo-*')?:[];
    $logos=[];
    foreach($files as $file){
        if(is_file($file)&&preg_match('/^site-logo-\d{14}-[a-f0-9]{8}\.(jpg|png|webp)$/',basename($file)))$logos[]=$file;
    }
    rsort($logos,SORT_STRING);
    return $logos?'images/'.basename($logos[0]):'images/logo.png';
}
function fmt12($v){if($v===null||$v==='')return '—';$t=strtotime((string)$v);return $t===false?(string)$v:date('g:i A',$t);}
function timeParts12($v){$t=strtotime((string)$v);if($t===false)$t=strtotime('08:00');return ['hour'=>date('g',$t),'minute'=>date('i',$t),'period'=>date('A',$t)];}
function rows($sql,$args=[]){global $pdo;$s=$pdo->prepare($sql);$s->execute($args);return $s->fetchAll();}
function countRows($sql,$args=[]){global $pdo;$s=$pdo->prepare($sql);$s->execute($args);return (int)$s->fetchColumn();}
function auditLog($action,$details='',$userId=null){global $pdo;$s=$pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)');$s->execute([$userId,$action,substr((string)$details,0,500)]);}
function attendanceErrorMessage($error){
    $known=['CARD NOT REGISTERED','DUPLICATE SCAN IGNORED','An open attendance record from an earlier day needs administrator review.'];
    if(in_array($error->getMessage(),$known,true))return $error->getMessage();
    error_log('SmartTrack attendance scan failed: '.$error->getMessage());
    return 'SCAN FAILED. CONTACT AN ADMINISTRATOR.';
}
function scheduleForEmployee($employeeId,$department,$date){
    global $pdo;
    $s=$pdo->prepare("SELECT w.* FROM schedule_assignments a JOIN work_schedules w ON w.id=a.schedule_id WHERE (a.employee_id=? OR (a.employee_id IS NULL AND a.department=?)) AND a.effective_from<=? AND (a.effective_to IS NULL OR a.effective_to>=?) AND w.active=1 AND (w.effective_start IS NULL OR w.effective_start<=?) AND (w.effective_end IS NULL OR w.effective_end>=?) ORDER BY (a.employee_id IS NOT NULL) DESC,a.effective_from DESC LIMIT 1");
    $s->execute([$employeeId,$department,$date,$date,$date,$date]);
    $schedule=$s->fetch();
    if($schedule)return $schedule;
    return ['id'=>null,'name'=>'Default schedule','time_in'=>setting('time_in','08:00:00'),'time_out'=>setting('time_out','17:00:00'),'grace_minutes'=>(int)setting('late_grace_minutes','10'),'working_days'=>setting('work_days','Monday-Friday')];
}
function scheduleWorksOn($schedule,$date){
    $day=date('l',strtotime($date));
    $days=strtolower(str_replace(' ','',(string)$schedule['working_days']));
    if(in_array($days,['monday-friday','mon-fri'],true))return (int)date('N',strtotime($date))<=5;
    if($days==='everyday'||$days==='daily')return true;
    foreach(explode(',',$days) as $configured){if($configured===strtolower($day)||$configured===strtolower(substr($day,0,3)))return true;}
    return false;
}
function attendanceScheduleSnapshot($schedule){
    return [
        'id'=>$schedule['id']??null,
        'name'=>(string)($schedule['name']??'Default schedule'),
        'time_in'=>(string)($schedule['time_in']??'08:00:00'),
        'time_out'=>(string)($schedule['time_out']??'17:00:00'),
        'grace_minutes'=>(int)($schedule['grace_minutes']??10),
        'working_days'=>(string)($schedule['working_days']??'Monday-Friday')
    ];
}
function attendanceScheduleForRecord($attendance,$employeeId,$department,$date){
    if(!empty($attendance['scheduled_time_in'])&&!empty($attendance['scheduled_time_out'])){
        return [
            'id'=>$attendance['schedule_id']??null,
            'name'=>$attendance['schedule_name_snapshot']?:'Recorded schedule',
            'time_in'=>$attendance['scheduled_time_in'],
            'time_out'=>$attendance['scheduled_time_out'],
            'grace_minutes'=>(int)($attendance['scheduled_grace_minutes']??10),
            'working_days'=>(string)($attendance['scheduled_working_days']??'')
        ];
    }
    return attendanceScheduleSnapshot(scheduleForEmployee($employeeId,$department,$date));
}
function processAttendance($uid,$source='physical',$adminId=null,$reason=''){
    global $pdo;
    if(!in_array($source,['physical','manual','admin'],true))throw new Exception('Invalid attendance source.');
    $pdo->beginTransaction();
    try{
        $s=$pdo->prepare("SELECT id,employee_code,full_name,department FROM employees WHERE rfid_uid=? AND status='active' LIMIT 1 FOR UPDATE");
        $s->execute([$uid]);$employee=$s->fetch();
        if(!$employee)throw new Exception('CARD NOT REGISTERED');
        $s=$pdo->prepare('SELECT id FROM attendance_events WHERE employee_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND) ORDER BY id DESC LIMIT 1');
        $s->execute([$employee['id']]);
        if($s->fetchColumn())throw new Exception('DUPLICATE SCAN IGNORED');
        $s=$pdo->query('SELECT NOW() AS clock_now,CURDATE() AS work_date');$clock=$s->fetch();
        $date=$clock['work_date'];$schedule=scheduleForEmployee($employee['id'],$employee['department'],$date);
        $s=$pdo->prepare('SELECT id,attendance_date,time_in,attendance_status,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days FROM attendance WHERE employee_id=? AND attendance_date IN (?,DATE_SUB(?,INTERVAL 1 DAY)) AND time_in IS NOT NULL AND time_out IS NULL ORDER BY attendance_date DESC,id DESC LIMIT 1 FOR UPDATE');
        $s->execute([$employee['id'],$date,$date]);$open=$s->fetch();
        if(!$open){
            $s=$pdo->prepare('SELECT id,attendance_date,time_in,time_out,late_status,attendance_status,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days FROM attendance WHERE employee_id=? AND attendance_date=? AND time_in IS NOT NULL AND time_out IS NOT NULL ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $s->execute([$employee['id'],$date]);$completed=$s->fetch();
            if($completed){
                $completedSchedule=attendanceScheduleForRecord($completed,$employee['id'],$employee['department'],$date);
                $pdo->commit();
                return ['employee'=>$employee,'message'=>'ATTENDANCE ALREADY COMPLETED FOR TODAY','time_in'=>date('g:i A',strtotime($completed['time_in'])),'time_out'=>date('g:i A',strtotime($completed['time_out'])),'late_status'=>$completed['late_status'],'attendance_status'=>$completed['attendance_status'],'attendance_date'=>$date,'schedule'=>$completedSchedule['name'],'scheduled_time_in'=>fmt12($completedSchedule['time_in']),'scheduled_time_out'=>fmt12($completedSchedule['time_out'])];
            }
        }
        if($open){
            $date=$open['attendance_date'];$schedule=attendanceScheduleForRecord($open,$employee['id'],$employee['department'],$date);
            $isOvernight=strtotime($schedule['time_out'])<=strtotime($schedule['time_in']);
            if($date!==$clock['work_date']&&!$isOvernight)throw new Exception('An open attendance record from an earlier day needs administrator review.');
            $s=$pdo->prepare('SELECT event_type FROM attendance_events WHERE attendance_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $s->execute([$open['id']]);$lastEvent=$s->fetchColumn();
            if(in_array($lastEvent,['BREAK START','LUNCH START'],true))throw new Exception('Finish the current break or lunch before recording time-out.');
            $scheduledOut=DateTime::createFromFormat('Y-m-d H:i:s',$date.' '.$schedule['time_out']);
            if($scheduledOut&&$isOvernight)$scheduledOut->modify('+1 day');
            $actualOut=new DateTime($clock['clock_now']);
            if(in_array($open['attendance_status'],['REST DAY','HOLIDAY','HALF DAY'],true))$attendanceStatus=$open['attendance_status'];
            elseif($scheduledOut&&$actualOut<$scheduledOut)$attendanceStatus='UNDERTIME';
            else $attendanceStatus=$open['attendance_status']==='LATE'?'LATE':'PRESENT';
            $s=$pdo->prepare('UPDATE attendance SET time_out=?,time_out_source=?,time_out_admin_id=?,attendance_status=? WHERE id=? AND time_out IS NULL');
            $s->execute([$clock['clock_now'],$source,$adminId,$attendanceStatus,$open['id']]);
            if($s->rowCount()!==1)throw new Exception('Attendance changed concurrently. Please scan again.');
            $attendanceId=$open['id'];$event='TIME OUT';$statusMessage='TIME OUT RECORDED';
        }else{
            $s=$pdo->prepare('SELECT id,attendance_status,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days FROM attendance WHERE employee_id=? AND attendance_date=? AND time_in IS NULL AND time_out IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $s->execute([$employee['id'],$date]);$placeholder=$s->fetch();
            if($placeholder&&(!empty($placeholder['scheduled_time_in']))&&(!empty($placeholder['scheduled_time_out']))){
                $schedule=attendanceScheduleForRecord($placeholder,$employee['id'],$employee['department'],$date);
            }
            $s=$pdo->prepare('SELECT id FROM holidays WHERE holiday_date=?');$s->execute([$date]);$holiday=(bool)$s->fetchColumn();
            $attendanceStatus=$holiday?'HOLIDAY':(!scheduleWorksOn($schedule,$date)?'REST DAY':'PRESENT');
            $scheduledIn=DateTime::createFromFormat('Y-m-d H:i:s',$date.' '.$schedule['time_in']);
            if($scheduledIn){$scheduledIn->modify('+'.(int)$schedule['grace_minutes'].' minutes');if(new DateTime($clock['clock_now'])>$scheduledIn&&$attendanceStatus==='PRESENT')$attendanceStatus='LATE';}
            $lateStatus=$attendanceStatus==='LATE'?'Late':'On Time';
            $snapshot=attendanceScheduleSnapshot($schedule);
            if($placeholder){
                if($placeholder['attendance_status']==='HALF DAY')$attendanceStatus='HALF DAY';
                $pdo->prepare('UPDATE attendance SET time_in=?,late_status=?,attendance_status=?,time_in_source=?,time_in_admin_id=?,schedule_id=?,schedule_name_snapshot=?,scheduled_time_in=?,scheduled_time_out=?,scheduled_grace_minutes=?,scheduled_working_days=? WHERE id=?')->execute([$clock['clock_now'],$lateStatus,$attendanceStatus,$source,$adminId,$snapshot['id'],$snapshot['name'],$snapshot['time_in'],$snapshot['time_out'],$snapshot['grace_minutes'],$snapshot['working_days'],$placeholder['id']]);
                $attendanceId=(int)$placeholder['id'];
            }else{
                $pdo->prepare('INSERT INTO attendance(employee_id,attendance_date,time_in,late_status,attendance_status,time_in_source,time_in_admin_id,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$employee['id'],$date,$clock['clock_now'],$lateStatus,$attendanceStatus,$source,$adminId,$snapshot['id'],$snapshot['name'],$snapshot['time_in'],$snapshot['time_out'],$snapshot['grace_minutes'],$snapshot['working_days']]);
                $attendanceId=(int)$pdo->lastInsertId();
            }
            $event='TIME IN';$statusMessage='TIME IN RECORDED';
        }
        $s=$pdo->prepare('INSERT INTO attendance_events(employee_id,attendance_id,event_type,source,admin_id,reason,created_at) VALUES(?,?,?,?,?,?,?)');
        $s->execute([$employee['id'],$attendanceId,$event,$source,$adminId,$reason!==''?$reason:null,$clock['clock_now']]);
        if($source==='manual')auditLog('manual_attendance',$event.' · '.$employee['employee_code'].' · '.$date.' · '.trim($reason),$adminId);
        $s=$pdo->prepare('SELECT time_in,time_out,late_status,attendance_status FROM attendance WHERE id=?');$s->execute([$attendanceId]);$record=$s->fetch();
        $pdo->commit();
        return ['employee'=>$employee,'message'=>$statusMessage,'time_in'=>empty($record['time_in'])?null:date('g:i A',strtotime($record['time_in'])),'time_out'=>empty($record['time_out'])?null:date('g:i A',strtotime($record['time_out'])),'late_status'=>$record['late_status'],'attendance_status'=>$record['attendance_status'],'attendance_date'=>$date,'schedule'=>$schedule['name'],'scheduled_time_in'=>fmt12($schedule['time_in']),'scheduled_time_out'=>fmt12($schedule['time_out'])];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function reconcileAttendanceDate($date,$adminId=null){
    global $pdo;
    $dateText=(string)$date;
    $parsed=DateTime::createFromFormat('!Y-m-d',$dateText);
    if(!$parsed||$parsed->format('Y-m-d')!==$dateText||$dateText>=date('Y-m-d'))throw new Exception('Attendance reconciliation is available for completed dates only.');
    $created=0;
    $pdo->beginTransaction();
    try{
        $now=new DateTimeImmutable((string)$pdo->query('SELECT NOW()')->fetchColumn());
        $employees=rows("SELECT id,department FROM employees WHERE status='active' ORDER BY id");
        foreach($employees as $person){
            $lock=$pdo->prepare('SELECT id FROM employees WHERE id=? FOR UPDATE');
            $lock->execute([$person['id']]);
            $schedule=attendanceScheduleSnapshot(scheduleForEmployee($person['id'],$person['department'],$dateText));
            $holiday=$pdo->prepare('SELECT id FROM holidays WHERE holiday_date=?');
            $holiday->execute([$dateText]);
            $status=$holiday->fetchColumn()?'HOLIDAY':(!scheduleWorksOn($schedule,$dateText)?'REST DAY':null);
            $existing=$pdo->prepare('SELECT id FROM attendance WHERE employee_id=? AND attendance_date=? ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $existing->execute([$person['id'],$dateText]);
            if($existing->fetchColumn())continue;
            if($status===null){
                $scheduledEnd=DateTimeImmutable::createFromFormat('Y-m-d H:i:s',$dateText.' '.$schedule['time_out']);
                if($scheduledEnd&&strtotime($schedule['time_out'])<=strtotime($schedule['time_in']))$scheduledEnd=$scheduledEnd->modify('+1 day');
                if($scheduledEnd&&$now<$scheduledEnd)throw new Exception('Wait until every applicable shift has ended before reconciling this date.');
                $leaveQuery=$pdo->prepare("SELECT l.id,t.deduct_credits,t.insufficient_status FROM leave_requests l LEFT JOIN leave_types t ON t.id=l.leave_type_id WHERE l.employee_id=? AND l.status='Approved' AND l.leave_date<=? AND COALESCE(l.leave_end_date,l.leave_date)>=? LIMIT 1");
                $leaveQuery->execute([$person['id'],$dateText,$dateText]);
                $approvedLeave=$leaveQuery->fetch();
                if($approvedLeave){
                    $deducted=$pdo->prepare('SELECT id FROM leave_credit_transactions WHERE leave_request_id=? AND amount<0 LIMIT 1');
                    $deducted->execute([$approvedLeave['id']]);
                    $status=(int)$approvedLeave['deduct_credits']===1&&$deducted->fetchColumn()?'ON LEAVE':($approvedLeave['insufficient_status']?:'ABSENT');
                }else{$status='ABSENT';}
            }
            $pdo->prepare("INSERT INTO attendance(employee_id,attendance_date,attendance_status,time_in_source,time_in_admin_id,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days) VALUES(?,?,?,'admin',?,?,?,?,?,?,?)")
                ->execute([$person['id'],$dateText,$status,$adminId,$schedule['id'],$schedule['name'],$schedule['time_in'],$schedule['time_out'],$schedule['grace_minutes'],$schedule['working_days']]);
            $created++;
        }
        auditLog('attendance_reconciled',$dateText.' · '.$created.' records added.'.($adminId===null?' · scheduled':' · administrator run'),$adminId);
        $pdo->commit();
        return $created;
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
}
?>
