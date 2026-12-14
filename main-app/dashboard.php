<?php
ob_start();
require 'auth.php';
require_once __DIR__.'/reporting.php';
$admin=$_SESSION['role']==='admin';
$navigationItems=[
    ['label'=>'Dashboard','slug'=>'dashboard','icon'=>'dashboard','active_pages'=>['dashboard']],
];
if($admin)$navigationItems[]=['label'=>'RFID Attendance','slug'=>'rfid','icon'=>'rfid','active_pages'=>['rfid','manual_rfid','settings']];
$navigationItems[]=['label'=>'Attendance Records','slug'=>'records','icon'=>'records','active_pages'=>['records']];
if($admin){
    $navigationItems[]=['label'=>'Employees','slug'=>'employees','icon'=>'employees','active_pages'=>['employees']];
    $navigationItems[]=['label'=>'Admin Accounts','slug'=>'admins','icon'=>'admins','active_pages'=>['admins']];
}
$navigationItems[]=['label'=>'Leave Management','slug'=>'leave','icon'=>'leave','active_pages'=>['leave','leave_credits','leave_types']];
if($admin){
    $navigationItems[]=['label'=>'Scheduling','slug'=>'schedules','icon'=>'settings','active_pages'=>['schedules']];
    $navigationItems[]=['label'=>'Reports','slug'=>'reports','icon'=>'reports','active_pages'=>['reports']];
}
$adminPages=['rfid','employees','admins','reports','settings','leave_credits','leave_types','schedules','manual_rfid'];
$page=$_GET['page']??'dashboard';
if(!$admin&&in_array($page,$adminPages,true)){http_response_code(403);exit('Access denied.');}
$allowedPages=$admin
    ?['dashboard','account','records','rfid','employees','admins','reports','settings','leave','leave_credits','leave_types','schedules','manual_rfid']
    :['dashboard','account','records','leave'];
if(!in_array($page,$allowedPages,true))$page='dashboard';
if(isset($_SESSION['manual_rfid_until'])&&((int)$_SESSION['manual_rfid_until']<time()||(int)($_SESSION['manual_rfid_last_activity']??0)+600<time()))unset($_SESSION['manual_rfid_until'],$_SESSION['manual_rfid_last_activity']);
$manualActive=$admin&&isset($_SESSION['manual_rfid_until']);
$flash=$_SESSION['flash']??'';unset($_SESSION['flash']);
$employee=rows('SELECT e.*,u.profile_picture FROM employees e LEFT JOIN users u ON u.id=e.user_id WHERE e.user_id=? LIMIT 1',[$_SESSION['user_id']])[0]??null;
$empId=(int)($employee['id']??0);
$self=rows('SELECT username,role,full_name,first_name,middle_name,last_name,date_of_birth,contact_number,email_address,physical_address,profile_picture,profile_picture_mime,status,created_at,last_login_at FROM users WHERE id=?',[$_SESSION['user_id']])[0]??['profile_picture'=>null,'profile_picture_mime'=>null,'status'=>'active'];
$today=countRows('SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE()');
$totalEmp=countRows("SELECT COUNT(*) FROM employees WHERE status='active'");
$pending=countRows("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'");
$myToday=$empId?countRows('SELECT COUNT(*) FROM attendance WHERE employee_id=? AND attendance_date=CURDATE()',[$empId]):0;
$myCount=$empId?countRows('SELECT COUNT(*) FROM attendance WHERE employee_id=?',[$empId]):0;
$myPending=$empId?countRows("SELECT COUNT(*) FROM leave_requests WHERE employee_id=? AND status='Pending'",[$empId]):0;
$leaveTypes=rows('SELECT * FROM leave_types WHERE active=1 ORDER BY name');
$recentDashboardActivity=[];
if($page==='dashboard'){
    $recentDashboardActivity=$admin
        ?rows('SELECT e.full_name,e.employee_code,a.attendance_date,a.time_in,a.attendance_status FROM attendance a JOIN employees e ON e.id=a.employee_id ORDER BY a.attendance_date DESC,a.id DESC LIMIT 5')
        :($empId?rows('SELECT e.full_name,e.employee_code,a.attendance_date,a.time_in,a.attendance_status FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE a.employee_id=? ORDER BY a.attendance_date DESC,a.id DESC LIMIT 5',[$empId]):[]);
}
function dashboardQueryDate($value,$fallback){
    if(!is_string($value))return $fallback;
    $date=DateTime::createFromFormat('!Y-m-d',$value);
    return $date&&$date->format('Y-m-d')===$value?$value:$fallback;
}
$reportFrom=dashboardQueryDate($_GET['from']??'',date('Y-m-01'));
$reportTo=dashboardQueryDate($_GET['to']??'',date('Y-m-d'));
if($reportTo<$reportFrom)$reportTo=$reportFrom;
$reportDepartment=trim($_GET['department']??'');
$reportEmployee=(int)($_GET['employee_id']??0);
$reportDepartments=rows("SELECT department FROM employees WHERE department<>'' GROUP BY department ORDER BY department");
$reportEmployees=rows("SELECT id,employee_code,full_name,department FROM employees ORDER BY full_name");
$reportSummary=[];$reportByStatus=[];
if($page==='reports'){
    $where='a.attendance_date BETWEEN ? AND ?';
    $args=[$reportFrom,$reportTo];
    if($reportDepartment!==''){$where.=' AND e.department=?';$args[]=$reportDepartment;}
    if($reportEmployee>0){$where.=' AND e.id=?';$args[]=$reportEmployee;}
    $reportSummary=rows("SELECT COUNT(*) total,COALESCE(SUM(a.attendance_status='PRESENT'),0) present,COALESCE(SUM(a.attendance_status='LATE'),0) late,COALESCE(SUM(a.attendance_status='ABSENT'),0) absent,COALESCE(SUM(a.attendance_status='ON LEAVE'),0) on_leave FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE $where",$args)[0]??[];
    $reportByStatus=rows("SELECT a.attendance_status,COUNT(*) total FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE $where GROUP BY a.attendance_status ORDER BY total DESC",$args);
}
function avatarPath($path){return $path&&preg_match('#^(profiles|leave_docs)/[a-f0-9]{32}\.(jpg|png|webp|pdf)$#',(string)$path)?'uploads/'.$path:'images/icons/profile-default.svg';}
function avatar($userId,$legacyPath,$name='Profile picture'){
    $src=(int)$userId>0?'profile-picture.php?id='.(int)$userId:avatarPath($legacyPath);
    return '<img class="avatar" src="'.h($src).'" alt="'.h($name).'">';
}
$siteLogo=siteLogoPath();
$siteLogoVersion=(string)filemtime(__DIR__.'/'.$siteLogo);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SmartTrack</title><link rel="icon" href="<?=h($siteLogo)?>?v=<?=h($siteLogoVersion)?>"><link rel="stylesheet" href="style.css?v=20261214b"></head><body><div class="layout"><aside class="sidebar" id="appSidebar"><div class="sidebar-head"><div class="brand-lockup"><img class="brand-logo" src="<?=h($siteLogo)?>?v=<?=h($siteLogoVersion)?>" alt=""><span class="brand-name">SMARTTRACK</span></div><button class="sidebar-toggle" id="sidebarToggle" type="button" aria-expanded="false" aria-controls="sidebarMenu"><span>Menu</span><span class="toggle-bars" aria-hidden="true"><i></i><i></i><i></i></span></button></div><div class="separator"></div><div class="sidebar-content" id="sidebarMenu"><nav class="sidebar-nav" aria-label="Main navigation"><?php foreach($navigationItems as $item):$isNavigationActive=in_array($page,$item['active_pages'],true);?><a class="nav-link <?=$isNavigationActive?'active':''?>" href="dashboard.php?page=<?=h($item['slug'])?>" <?=$isNavigationActive?'aria-current="page"':''?>><img class="nav-icon" src="images/icons/<?=$item['icon']?>.svg" alt=""><span><?=h($item['label'])?></span></a><?php endforeach;?></nav><div class="sidebar-account"><a class="nav-link <?=($page==='account'?'active':'')?>" href="dashboard.php?page=account" <?=$page==='account'?'aria-current="page"':''?>><img class="nav-icon" src="images/icons/account.svg" alt=""><span>My Account</span></a></div><div class="logout-area"><form method="post" action="logout.php" data-confirm-form="Are you sure you want to log out?"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><button class="logout-link" type="submit"><img class="nav-icon" src="images/icons/logout.svg" alt=""><span>Log out</span></button></form></div></div></aside><main class="main"><header class="topbar"><span><?=date('l, F d, Y')?><?php if($manualActive):?> <b class="manual-indicator">· MANUAL RFID ACTIVE</b><?php endif;?></span><span class="user-summary"><?=avatar($_SESSION['user_id'],$self['profile_picture'],$_SESSION['full_name'])?><?=h($_SESSION['full_name'])?> &nbsp; | &nbsp; <?=strtoupper(h($_SESSION['role']))?></span></header><?php if($flash):?><div class="flash"><?=h($flash)?></div><?php endif;?>
<?php if($page==='dashboard'):?><section class="content"><h2><?=($admin?'ADMIN':'EMPLOYEE')?> DASHBOARD</h2><p class="muted">Welcome back, <?=h($_SESSION['full_name'])?>.</p><div class="stats"><?php if($admin):?><div class="stat"><small>ACTIVE EMPLOYEES</small><strong><?=$totalEmp?></strong></div><div class="stat"><small>ATTENDANCE TODAY</small><strong><?=$today?></strong></div><div class="stat"><small>PENDING LEAVE</small><strong><?=$pending?></strong></div><?php else:?><div class="stat"><small>MY ATTENDANCE TODAY</small><strong><?=$myToday?></strong></div><div class="stat"><small>MY ATTENDANCE RECORDS</small><strong><?=$myCount?></strong></div><div class="stat"><small>MY PENDING LEAVE</small><strong><?=$myPending?></strong></div><?php endif;?></div><h3>QUICK SUMMARY</h3><div class="panel"><p><b>Today:</b> <?=date('F d, Y')?></p><p><b>Role:</b> <?=h(ucfirst($_SESSION['role']))?></p><p><b>Scheduled time-in:</b> <?=h(fmt12(setting('time_in','08:00')) )?> &nbsp; <b>Time-out:</b> <?=h(fmt12(setting('time_out','17:00')) )?></p><?php if($employee):$assigned=scheduleForEmployee($empId,$employee['department'],date('Y-m-d'));?><p><b>Assigned schedule:</b> <?=h($assigned['name'])?> · <?=h(fmt12($assigned['time_in']))?>–<?=h(fmt12($assigned['time_out']))?></p><?php endif;?></div><div class="quick-links"><?php if($admin):?><a href="dashboard.php?page=employees">MANAGE EMPLOYEES</a><a href="dashboard.php?page=schedules">SCHEDULES</a><a href="dashboard.php?page=manual_rfid">MANUAL RFID ENTRY</a><?php else:?><a href="dashboard.php?page=records">MY ATTENDANCE</a><a href="dashboard.php?page=leave">LEAVE APPLICATION</a><a href="dashboard.php?page=account">MY PROFILE</a><?php endif;?></div></section>
<section class="section-card live-attendance-section" data-live-attendance>
    <div class="section-heading"><div><h3>Live attendance status</h3><p class="muted">Status refreshes automatically while this page is open.</p></div></div>
    <p class="muted" data-live-status-message role="status" aria-live="polite">Loading attendance status...</p>
    <div class="table-wrap" data-live-status-table hidden></div>
</section>
<?php elseif(in_array($page,['rfid','settings'],true)):?><section class="content"><h2>RFID ATTENDANCE</h2><p class="muted">Scan employee cards, use manual entry when the reader is unavailable, or review the attendance rules.</p><section data-tab-section="scanner"><div class="rfid-wrap"><div class="rfid-card"><h3>RFID CARD READER</h3><p>Scan a registered employee card using the USB RFID reader.</p><div class="rfid-live-clock"><span id="mainRfidDate"><?=date('l, F d, Y')?></span><strong id="mainRfidTime">--:--:--</strong></div><label>SCANNED RFID</label><input id="scanInput" readonly placeholder="Waiting for card scan"><p id="scanStatus" class="scan-status">READY TO SCAN</p><div id="scanDetails"></div></div></div><a class="button secondary manual-attendance-link" href="dashboard.php?page=manual_rfid">Manual Attendance</a></section><section data-tab-section="rules"><p class="muted">These rules apply when an employee does not have an active assigned schedule. Changes affect future scans only.</p><form class="form-grid settings-grid" method="post" action="action.php" data-confirm-form="Apply these attendance rules to future scans?"><input type="hidden" name="action" value="save_settings"><?php $tin=timeParts12(setting('time_in','08:00'));$tout=timeParts12(setting('time_out','17:00'));?><label>DEFAULT TIME-IN<div class="time-selects"><select name="time_in_hour"><?php for($i=1;$i<=12;$i++):?><option value="<?=$i?>" <?=$tin['hour']==$i?'selected':''?>><?=$i?></option><?php endfor;?></select><span>:</span><select name="time_in_minute"><?php for($i=0;$i<60;$i++):$m=sprintf('%02d',$i);?><option value="<?=$m?>" <?=$tin['minute']===$m?'selected':''?>><?=$m?></option><?php endfor;?></select><select name="time_in_period"><option <?=$tin['period']==='AM'?'selected':''?>>AM</option><option <?=$tin['period']==='PM'?'selected':''?>>PM</option></select></div></label><label>DEFAULT TIME-OUT<div class="time-selects"><select name="time_out_hour"><?php for($i=1;$i<=12;$i++):?><option value="<?=$i?>" <?=$tout['hour']==$i?'selected':''?>><?=$i?></option><?php endfor;?></select><span>:</span><select name="time_out_minute"><?php for($i=0;$i<60;$i++):$m=sprintf('%02d',$i);?><option value="<?=$m?>" <?=$tout['minute']===$m?'selected':''?>><?=$m?></option><?php endfor;?></select><select name="time_out_period"><option <?=$tout['period']==='AM'?'selected':''?>>AM</option><option <?=$tout['period']==='PM'?'selected':''?>>PM</option></select></div></label><label>LATE GRACE PERIOD (MINUTES)<input type="number" min="0" max="600" name="late_grace_minutes" required value="<?=h(setting('late_grace_minutes','10'))?>"></label><label>BREAK DURATION (MINUTES)<input type="number" min="0" max="600" name="break_minutes" required value="<?=h(setting('break_minutes','15'))?>"></label><label>LUNCH DURATION (MINUTES)<input type="number" min="0" max="600" name="lunch_minutes" required value="<?=h(setting('lunch_minutes','60'))?>"></label><label>DEFAULT WORKING DAYS<input name="work_days" required value="<?=h(setting('work_days','Monday-Friday'))?>"></label><label>MANUAL ENTRY SESSION (MINUTES)<input type="number" min="1" max="60" name="manual_entry_minutes" required value="<?=h(setting('manual_entry_minutes','10'))?>"></label><div class="form-actions"><button>SAVE ATTENDANCE RULES</button></div></form><div class="panel"><b>Attendance policy:</b> time-in is late after the assigned schedule's grace period; early time-out is marked UNDERTIME. Overnight schedules use the following calendar day for time-out.</div><p class="muted">Break intervals are stored for schedule administration; overtime calculation is not enabled in this version.</p></section></section>
<?php elseif($page==='employees'): include __DIR__.'/employee-management.php'; ?>
<?php elseif($page==='admins'):
$edit=(int)($_GET['edit']??0);
$a=$edit?(rows("SELECT * FROM users WHERE id=? AND role='admin'",[$edit])[0]??null):null;
$data=rows("SELECT id,full_name,username,status,profile_picture FROM users WHERE role='admin' ORDER BY full_name");
?><section class="content"><h2>ADMIN ACCOUNT MANAGEMENT</h2><p class="muted">Create administrators and manage their profile pictures.</p><form class="form-grid" enctype="multipart/form-data" method="post" action="action.php"><input type="hidden" name="action" value="admin_save"><input type="hidden" name="id" value="<?=h($a['id']??0)?>"><label>ADMIN NAME<input name="full_name" required value="<?=h($a['full_name']??'')?>"></label><label>USERNAME<input name="username" required value="<?=h($a['username']??'')?>"></label><label><?=$a?'NEW PASSWORD (OPTIONAL)':'PASSWORD'?><input type="password" name="password" <?=$a?'':'required minlength="6"'?> placeholder="<?=$a?'Leave blank to keep current':'At least 6 characters'?>"></label><label>PROFILE PICTURE<input type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp"></label><?php if($a&&(!empty($a['profile_picture'])||!empty($a['profile_picture_mime']))):?><label class="check-label"><input type="checkbox" name="remove_profile_picture" value="1"> REMOVE CURRENT PICTURE</label><?php endif;?><label>STATUS<select name="status"><option value="active" <?=($a['status']??'active')==='active'?'selected':''?>>Active</option><option value="inactive" <?=($a['status']??'')==='inactive'?'selected':''?>>Inactive</option></select></label><div class="form-actions"><button><?=$a?'SAVE ADMIN':'ADD ADMIN'?></button><?php if($a):?><a class="button secondary" href="dashboard.php?page=admins">CANCEL</a><?php endif;?></div></form><div class="table-wrap"><table class="admin-accounts-table"><colgroup><col class="admin-col-name"><col class="admin-col-username"><col class="admin-col-status"><col class="admin-col-actions"></colgroup><tr><th>ADMIN</th><th>USERNAME</th><th>STATUS</th><th>ACTIONS</th></tr><?php foreach($data as $r):?><tr><td class="person-cell"><?=avatar($r['id'],$r['profile_picture'],$r['full_name'])?><span><?=h($r['full_name'])?></span></td><td><?=h($r['username'])?></td><td><?=h($r['status'])?></td><td><div class="admin-actions"><a class="action-button" href="dashboard.php?page=admins&amp;edit=<?=$r['id']?>">EDIT</a><?php if((int)$r['id']!==(int)$_SESSION['user_id']):?><form class="inline" method="post" action="action.php"><input type="hidden" name="action" value="admin_status"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="small-button" type="submit"><?=$r['status']==='active'?'Deactivate':'Activate'?></button></form><?php endif;?></div></td></tr><?php endforeach;?></table></div></section>
<?php elseif($page==='manual_rfid'):$recent=rows("SELECT ev.created_at,ev.event_type,ev.source,ev.reason,e.employee_code,e.full_name,u.full_name admin_name FROM attendance_events ev JOIN employees e ON e.id=ev.employee_id LEFT JOIN users u ON u.id=ev.admin_id WHERE ev.source='manual' ORDER BY ev.id DESC LIMIT 50");?><section class="content"><h2>MANUAL RFID UID ENTRY</h2><p class="muted">Authorized administrators can record attendance when the physical RFID reader is unavailable.</p><?php if($manualActive):?><div class="notice manual-active"><b>MANUAL ENTRY MODE ACTIVE</b> · This session will expire after inactivity or the configured session duration.</div><form class="form-grid" method="post" action="action.php"><input type="hidden" name="action" value="manual_attendance"><label>EMPLOYEE RFID UID<input name="rfid_uid" maxlength="100" required autocomplete="off"></label><label>REASON FOR MANUAL ENTRY<input name="reason" maxlength="250" required placeholder="e.g. RFID reader unavailable"></label><div class="form-actions"><button>RECORD ATTENDANCE</button></div></form><form method="post" action="action.php"><input type="hidden" name="action" value="manual_mode"><input type="hidden" name="mode" value="disable"><button class="secondary">DEACTIVATE MANUAL MODE</button></form><?php else:?><div class="panel"><b>Manual mode is inactive.</b> Re-enter your administrator password to activate manual submissions for up to <?=h(setting('manual_entry_minutes','10'))?> minutes.</div><form class="form-grid" method="post" action="action.php"><input type="hidden" name="action" value="manual_mode"><input type="hidden" name="mode" value="enable"><label>CONFIRM ADMINISTRATOR PASSWORD<input type="password" name="password" required autocomplete="current-password"></label><div class="form-actions"><button>ACTIVATE MANUAL ENTRY</button></div></form><?php endif;?><h3>MANUAL ENTRY AUDIT HISTORY</h3><div class="table-wrap"><table><tr><th>DATE / TIME</th><th>EMPLOYEE</th><th>EVENT</th><th>ADMIN</th><th>REASON</th></tr><?php foreach($recent as $r):?><tr><td><?=h($r['created_at'])?></td><td><?=h($r['employee_code'].' · '.$r['full_name'])?></td><td><?=h($r['event_type'])?></td><td><?=h($r['admin_name']??'—')?></td><td><?=h($r['reason']??'—')?></td></tr><?php endforeach;?><?php if(!$recent):?><tr><td colspan="5">No manual attendance entries have been recorded.</td></tr><?php endif;?></table></div></section>
<?php elseif($page==='records'):
$sql='SELECT e.id employee_id,e.employee_code,e.full_name,u.id profile_user_id,u.profile_picture,a.id,a.attendance_date,a.time_in,a.time_out,a.late_status,a.attendance_status,a.time_in_source,a.time_out_source,a.schedule_id,a.schedule_name_snapshot,a.scheduled_time_in,a.scheduled_time_out,a.scheduled_grace_minutes,a.scheduled_working_days FROM attendance a JOIN employees e ON e.id=a.employee_id LEFT JOIN users u ON u.id=e.user_id';
$args=[];
if(!$admin){$sql.=' WHERE e.user_id=?';$args[]=$_SESSION['user_id'];}
$sql.=' ORDER BY a.attendance_date DESC,a.id DESC LIMIT 250';
$data=rows($sql,$args);
$recordEventMap=[];
if($data){
    $recordIds=array_map(function($record){return (int)$record['id'];},$data);
    $placeholders=implode(',',array_fill(0,count($recordIds),'?'));
    foreach(rows("SELECT id,attendance_id,event_type,source,admin_id,reason,created_at FROM attendance_events WHERE attendance_id IN ($placeholders) ORDER BY attendance_id,created_at,id",$recordIds) as $recordEvent){
        $recordEventMap[(int)$recordEvent['attendance_id']][]=$recordEvent;
    }
}
$correctionsSql='SELECT c.*,e.employee_code,e.full_name,a.attendance_date FROM attendance_corrections c JOIN employees e ON e.id=c.employee_id JOIN attendance a ON a.id=c.attendance_id';
$correctionArgs=[];
if(!$admin){$correctionsSql.=' WHERE e.user_id=?';$correctionArgs[]=$_SESSION['user_id'];}
$correctionsSql.=' ORDER BY c.id DESC LIMIT 100';
$corrections=rows($correctionsSql,$correctionArgs);
$attendanceEventSql='SELECT ev.event_type,ev.source,ev.reason,ev.created_at,ev.attendance_id,e.employee_code,e.full_name,u.full_name admin_name,a.attendance_date FROM attendance_events ev JOIN employees e ON e.id=ev.employee_id LEFT JOIN users u ON u.id=ev.admin_id LEFT JOIN attendance a ON a.id=ev.attendance_id';
$attendanceEventArgs=[];
if(!$admin){$attendanceEventSql.=' WHERE e.user_id=?';$attendanceEventArgs[]=$_SESSION['user_id'];}
$attendanceEventSql.=' ORDER BY ev.id DESC LIMIT 200';
$attendanceEvents=rows($attendanceEventSql,$attendanceEventArgs);
$breakLunchTypes=['BREAK START','BREAK END','LUNCH START','LUNCH END'];
$breakLunchEvents=array_values(array_filter($attendanceEvents,function($event)use($breakLunchTypes){
    return in_array($event['event_type'],$breakLunchTypes,true);
}));
?>
<section class="content">
    <h2><?=$admin?'ATTENDANCE RECORDS':'MY ATTENDANCE RECORDS'?></h2>
    <?php if($admin):?><p class="muted">Generate scheduled absence/rest-day/holiday rows after a shift date has ended. Existing attendance and approved leave records are preserved.</p><form class="inline" method="post" action="action.php" data-confirm-form="Reconcile this date? Existing scans and approved leave will be preserved."><input type="hidden" name="action" value="reconcile_attendance"><label>RECONCILE DATE<input type="date" name="attendance_date" max="<?=date('Y-m-d',strtotime('-1 day'))?>" value="<?=date('Y-m-d',strtotime('-1 day'))?>" required></label><button>RECONCILE ATTENDANCE</button></form><?php endif;?>
    <div class="table-wrap attendance-records-wrap">
        <table class="attendance-records-table <?=$admin?'is-admin':''?>">
            <thead><tr><?php if($admin):?><th>EMPLOYEE</th><?php endif;?><th>DATE</th><th>SCHEDULE</th><th>TIME IN</th><th>TIME OUT</th><th>WORKED TIME</th><th>STATUS</th><th>SOURCE</th><th>ACTION</th></tr></thead>
            <tbody>
            <?php foreach($data as $r):$duration=attendanceReportDuration($r,$recordEventMap[(int)$r['id']]??[]);?>
                <tr>
                    <?php if($admin):?><td class="person-cell"><?=avatar($r['profile_user_id'],$r['profile_picture'],$r['full_name'])?><span><?=h($r['employee_code'].' · '.$r['full_name'])?></span></td><?php endif;?>
                    <td><?=h($r['attendance_date'])?></td>
                    <td><?=h($r['schedule_name_snapshot']?:'Not recorded')?><?php if($r['scheduled_time_in']&&$r['scheduled_time_out']):?><small><?=h(fmt12($r['scheduled_time_in']))?>–<?=h(fmt12($r['scheduled_time_out']))?></small><?php endif;?></td>
                    <td><?=h(fmt12($r['time_in']??null))?></td>
                    <td><?=h(fmt12($r['time_out']??null))?></td>
                    <td class="attendance-duration-cell">
                        <?php if(!empty($r['time_in'])):?>
                            <strong>Net <?=h(formatAttendanceDuration($duration['net_worked_minutes']))?></strong>
                            <?php if($duration['has_open_event']):?><small>Break/lunch interval is still open.</small><?php endif;?>
                            <details><summary>Duration details</summary><dl><div><dt>Gross</dt><dd><?=h(formatAttendanceDuration($duration['gross_minutes']))?></dd></div><div><dt>Break</dt><dd><?=h(formatAttendanceDuration($duration['break_minutes']))?></dd></div><div><dt>Lunch</dt><dd><?=h(formatAttendanceDuration($duration['lunch_minutes']))?></dd></div></dl></details>
                        <?php else:?>—<?php endif;?>
                    </td>
                    <td><?=h($r['attendance_status']??$r['late_status']??'—')?></td>
                    <td><span>IN: <?=h($r['time_in_source']??'admin')?></span><?php if($r['time_out']):?><small>OUT: <?=h($r['time_out_source']??'physical')?></small><?php endif;?></td>
                    <td><button class="small-button correction-trigger" type="button" aria-label="<?=h('Request a correction for '.$r['employee_code'].' on '.$r['attendance_date'])?>" data-attendance-id="<?=$r['id']?>" data-status="<?=h($r['attendance_status'])?>" data-time-in="<?=h($r['time_in']?date('H:i',strtotime($r['time_in'])):'')?>" data-time-out="<?=h($r['time_out']?date('H:i',strtotime($r['time_out'])):'')?>">Request correction</button></td>
                </tr>
            <?php endforeach;?>
            <?php if(!$data):?><tr><td colspan="<?=$admin?9:8?>" class="empty-state">No attendance records available.</td></tr><?php endif;?>
            </tbody>
        </table>
    </div>
<dialog class="app-modal attendance-correction-dialog" id="attendanceCorrectionDialog" aria-labelledby="attendanceCorrectionTitle">
    <div class="app-modal-header">
        <h2 id="attendanceCorrectionTitle">Modify attendance</h2>
        <button class="modal-close" type="button" data-correction-close>Close</button>
    </div>
    <form class="form-grid correction-form" method="post" action="action.php">
        <input type="hidden" name="action" value="attendance_correction_request">
        <input type="hidden" name="attendance_id" value="">
        <label>Corrected status<select name="requested_status" required><option value="PRESENT">PRESENT</option><option value="LATE">LATE</option><option value="ABSENT">ABSENT</option><option value="ON LEAVE">ON LEAVE</option><option value="HALF DAY">HALF DAY</option><option value="REST DAY">REST DAY</option><option value="HOLIDAY">HOLIDAY</option><option value="UNDERTIME">UNDERTIME</option></select></label>
        <label>Corrected time in<input type="time" name="requested_time_in"></label>
        <label>Corrected time out<input type="time" name="requested_time_out"></label>
        <label class="correction-reason">Reason for correction<textarea name="reason" maxlength="250" rows="3" required placeholder="Explain what needs to be corrected"></textarea></label>
        <div class="form-actions"><button type="button" class="secondary" data-correction-close>Cancel</button><button type="submit">Submit request</button></div>
    </form>
</dialog>
<h3>ATTENDANCE CORRECTIONS</h3>
<div class="table-wrap attendance-corrections-wrap">
    <table class="attendance-corrections-table <?=$admin?'is-admin':''?>">
        <thead><tr><th>EMPLOYEE</th><th>DATE</th><th>REQUESTED STATUS</th><th>REQUESTED TIMES</th><th>REASON</th><th>STATUS</th><?php if($admin):?><th>REVIEW</th><?php endif;?></tr></thead>
        <tbody>
        <?php foreach($corrections as $c):?>
            <tr>
                <td><?=h($c['employee_code'].' · '.$c['full_name'])?></td>
                <td><?=h($c['attendance_date'])?></td>
                <td><?=h($c['requested_status'])?></td>
                <td><?=h($c['requested_time_in']?fmt12($c['requested_time_in']):'—')?>–<?=h($c['requested_time_out']?fmt12($c['requested_time_out']):'—')?></td>
                <td><?=h($c['reason'])?><?=!empty($c['rejection_reason'])?' · Rejected: '.h($c['rejection_reason']):''?></td>
                <td><?=h($c['status'])?></td>
                <?php if($admin):?><td><?php if($c['status']==='Pending'):?>
                    <form class="inline" method="post" action="action.php" data-confirm-form="Approve this attendance correction?"><input type="hidden" name="action" value="attendance_correction_status"><input type="hidden" name="id" value="<?=$c['id']?>"><input type="hidden" name="status" value="Approved"><button class="small-button">Approve</button></form>
                    <form class="inline reject-form" method="post" action="action.php"><input type="hidden" name="action" value="attendance_correction_status"><input type="hidden" name="id" value="<?=$c['id']?>"><input type="hidden" name="status" value="Rejected"><input name="rejection_reason" maxlength="250" required placeholder="Reason for rejection"><button class="small-button">Reject</button></form>
                <?php else:?>—<?php endif;?></td><?php endif;?>
            </tr>
        <?php endforeach;?>
        <?php if(!$corrections):?><tr><td colspan="<?=$admin?7:6?>" class="empty-state">No attendance corrections.</td></tr><?php endif;?>
        </tbody>
    </table>
</div>
<h3>BREAK AND LUNCH</h3>
<p class="muted attendance-break-intro">Record matching start and end events. Durations are reflected in each attendance record.</p>
<form class="form-grid attendance-break-form" method="post" action="action.php">
    <input type="hidden" name="action" value="break_lunch_event">
    <?php if($admin):?><label>Employee<select name="employee_id" required><option value="">Select an employee</option><?php foreach(rows("SELECT id,employee_code,full_name FROM employees WHERE status='active' ORDER BY full_name") as $employeeOption):?><option value="<?=$employeeOption['id']?>"><?=h($employeeOption['employee_code'].' · '.$employeeOption['full_name'])?></option><?php endforeach;?></select></label><?php endif;?>
    <label>Event<select name="kind" required><option value="BREAK START">Start break</option><option value="BREAK END">End break</option><option value="LUNCH START">Start lunch</option><option value="LUNCH END">End lunch</option></select></label>
    <div class="form-actions"><button>Record break or lunch event</button></div>
</form>
<div class="table-wrap attendance-break-events-wrap">
    <table class="attendance-break-events-table">
        <thead><tr><th>DATE / TIME</th><th>EMPLOYEE</th><th>EVENT</th><th>ATTENDANCE DATE</th><th>RECORDED BY</th><th>REASON</th></tr></thead>
        <tbody>
        <?php foreach($breakLunchEvents as $event):?>
            <tr><td><?=h($event['created_at'])?></td><td><?=h($event['employee_code'].' · '.$event['full_name'])?></td><td><?=h($event['event_type'])?></td><td><?=h($event['attendance_date']??'—')?></td><td><?=h($event['admin_name']??'System / employee')?></td><td><?=h($event['reason']??'—')?></td></tr>
        <?php endforeach;?>
        <?php if(!$breakLunchEvents):?><tr><td colspan="6" class="empty-state">No break or lunch events have been recorded.</td></tr><?php endif;?>
        </tbody>
    </table>
</div>
<h3>ATTENDANCE EVENT HISTORY</h3>
<div class="table-wrap attendance-events-wrap">
    <table class="attendance-events-table">
        <thead><tr><th>DATE / TIME</th><th>EMPLOYEE</th><th>ATTENDANCE DATE</th><th>EVENT</th><th>SOURCE</th><th>RECORDED BY</th><th>REASON</th></tr></thead>
        <tbody>
        <?php foreach($attendanceEvents as $event):?>
            <tr><td><?=h($event['created_at'])?></td><td><?=h($event['employee_code'].' · '.$event['full_name'])?></td><td><?=h($event['attendance_date']??'—')?></td><td><?=h($event['event_type'])?></td><td><?=h($event['source'])?></td><td><?=h($event['admin_name']??'System / employee')?></td><td><?=h($event['reason']??'—')?></td></tr>
        <?php endforeach;?>
        <?php if(!$attendanceEvents):?><tr><td colspan="7" class="empty-state">No attendance events have been recorded.</td></tr><?php endif;?>
        </tbody>
    </table>
</div>
</section>
<?php elseif($page==='reports'&&$admin):?><section class="content">
<h2>Attendance reports</h2><p class="muted">Review attendance totals for a date range. Choose dates to update the report.</p>
<form class="report-filters" method="get" action="dashboard.php"><input type="hidden" name="page" value="reports"><label>From date<input type="date" name="from" value="<?=h($reportFrom)?>" required></label><label>To date<input type="date" name="to" value="<?=h($reportTo)?>" required></label><label>Department<select name="department"><option value="">All departments</option><?php foreach($reportDepartments as $department):?><option value="<?=h($department['department'])?>" <?=$reportDepartment===$department['department']?'selected':''?>><?=h($department['department'])?></option><?php endforeach;?></select></label><label>Employee<select name="employee_id"><option value="">All employees</option><?php foreach($reportEmployees as $employeeOption):?><option value="<?=$employeeOption['id']?>" <?=$reportEmployee==(int)$employeeOption['id']?'selected':''?>><?=h($employeeOption['employee_code'].' · '.$employeeOption['full_name'])?></option><?php endforeach;?></select></label><button type="submit">Show report</button></form>
<p class="report-actions"><a class="button secondary" href="export.php?format=csv&amp;from=<?=h(rawurlencode($reportFrom))?>&amp;to=<?=h(rawurlencode($reportTo))?>&amp;department=<?=h(rawurlencode($reportDepartment))?>&amp;employee_id=<?=h($reportEmployee)?>">Download CSV</a> <a class="button secondary" href="print_report.php?from=<?=h(rawurlencode($reportFrom))?>&amp;to=<?=h(rawurlencode($reportTo))?>&amp;department=<?=h(rawurlencode($reportDepartment))?>&amp;employee_id=<?=h($reportEmployee)?>" target="_blank" rel="noopener">Print / Save PDF</a></p>
<p class="report-period">Report period: <b><?=h(date('M j, Y',strtotime($reportFrom)))?></b> to <b><?=h(date('M j, Y',strtotime($reportTo)))?></b></p>
<div class="stats report-stats"><div class="stat"><small>Attendance records</small><strong><?=h($reportSummary['total']??0)?></strong></div><div class="stat"><small>Late arrivals</small><strong><?=h($reportSummary['late']??0)?></strong></div><div class="stat"><small>Absences</small><strong><?=h($reportSummary['absent']??0)?></strong></div><div class="stat"><small>Leave days</small><strong><?=h($reportSummary['on_leave']??0)?></strong></div></div>
<section class="section-card"><div class="section-heading"><div><h3>Attendance by status</h3><p class="muted">Counts include every employee record in the selected period.</p></div></div><div class="table-wrap"><table><tr><th>Status</th><th>Records</th></tr><?php foreach($reportByStatus as $row):?><tr><td><?=h($row['attendance_status'])?></td><td><?=h($row['total'])?></td></tr><?php endforeach;?><?php if(!$reportByStatus):?><tr><td colspan="2" class="empty-state">No attendance records were found for these dates.</td></tr><?php endif;?></table></div></section>
</section>
<?php elseif(in_array($page,['leave','leave_credits','leave_types'],true)):
$leaveSql='SELECT l.*,e.full_name,e.employee_code,t.name type_name FROM leave_requests l JOIN employees e ON e.id=l.employee_id LEFT JOIN leave_types t ON t.id=l.leave_type_id';
$leaveArgs=[];
if(!$admin){$leaveSql.=' WHERE e.user_id=?';$leaveArgs[]=$_SESSION['user_id'];}
$leaveSql.=' ORDER BY l.id DESC';
$leaveRows=rows($leaveSql,$leaveArgs);
$creditRows=$admin?rows('SELECT e.id,e.employee_code,e.full_name,e.department,COALESCE(c.allocated,0) allocated,COALESCE(c.used,0) used FROM employees e LEFT JOIN employee_leave_credits c ON c.employee_id=e.id ORDER BY e.full_name'):[];
$creditHistory=$admin?rows('SELECT t.*,e.employee_code,e.full_name,u.full_name admin_name FROM leave_credit_transactions t JOIN employees e ON e.id=t.employee_id LEFT JOIN users u ON u.id=t.created_by ORDER BY t.id DESC LIMIT 100'):[];
$typeEdit=$admin&&(int)($_GET['edit']??0)?(rows('SELECT * FROM leave_types WHERE id=?',[(int)$_GET['edit']])[0]??null):null;
$leaveTypeRows=$admin?rows('SELECT * FROM leave_types ORDER BY name'):[];
$employeeCredit=$admin?null:(rows('SELECT allocated,used FROM employee_leave_credits WHERE employee_id=?',[$empId])[0]??['allocated'=>0,'used'=>0]);
?><section class="content"><h2>LEAVE MANAGEMENT</h2><p class="muted">Review leave requests, check available credits, and manage the leave types used by the system.</p>
<section data-leave-tab="requests"><div class="table-wrap"><table><tr><?php if($admin):?><th>EMPLOYEE</th><?php endif;?><th>TYPE</th><th>DATES</th><th>DAYS</th><th>REASON / DOCUMENT</th><th>STATUS</th><th>ACTION</th></tr><?php foreach($leaveRows as $r):?><tr><?php if($admin):?><td><?=h($r['employee_code'].' · '.$r['full_name'])?></td><?php endif;?><td><?=h($r['type_name']??'Other Leave')?></td><td><?=h($r['leave_date'])?><?=($r['leave_end_date']&&$r['leave_end_date']!==$r['leave_date'])?' – '.h($r['leave_end_date']):''?></td><td><?=h(number_format((float)$r['requested_days'],2))?></td><td><?=h($r['reason'])?><?php if($r['support_document']):?><br><a href="download.php?leave=<?=$r['id']?>">View attachment</a><?php endif;?><?php if($r['rejection_reason']):?><br><b>Rejected:</b> <?=h($r['rejection_reason'])?><?php endif;?></td><td><?=h($r['status'])?></td><?php if($admin):?><td><?php if($r['status']==='Pending'):?><form class="inline" method="post" action="action.php" data-confirm-form="Approve this leave? Attendance and leave credits will be updated."><input type="hidden" name="action" value="leave_status"><input type="hidden" name="id" value="<?=$r['id']?>"><input type="hidden" name="status" value="Approved"><button class="small-button">Approve</button></form><form class="inline reject-form" method="post" action="action.php"><input type="hidden" name="action" value="leave_status"><input type="hidden" name="id" value="<?=$r['id']?>"><input type="hidden" name="status" value="Rejected"><input name="rejection_reason" maxlength="250" required placeholder="Reason required"><button class="small-button">Reject</button></form><?php endif;?></td><?php else:?><td><?php if($r['status']==='Pending'):?><form method="post" action="action.php"><input type="hidden" name="action" value="leave_cancel"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="small-button">Cancel</button></form><?php endif;?></td><?php endif;?></tr><?php endforeach;?><?php if(!$leaveRows):?><tr><td colspan="<?=$admin?7:6?>">No leave applications.</td></tr><?php endif;?></table></div></section>
<?php if(!$admin):?><section data-leave-tab="apply"><div class="panel"><b>Available leave credits:</b> <?=h(number_format(max(0,(float)$employeeCredit['allocated']-(float)$employeeCredit['used']),2))?> days · <b>Used:</b> <?=h(number_format((float)$employeeCredit['used'],2))?> / <?=h(number_format((float)$employeeCredit['allocated'],2))?></div><form class="form-grid leave-form" enctype="multipart/form-data" method="post" action="action.php"><input type="hidden" name="action" value="leave_submit"><label>LEAVE TYPE<select name="leave_type_id" required><option value="">Select type</option><?php foreach($leaveTypes as $type):?><option value="<?=$type['id']?>" data-requires-document="<?=$type['requires_document']?>"><?=h($type['name'])?><?=$type['requires_document']?' (document required)':''?></option><?php endforeach;?></select></label><label>START DATE<input type="date" name="leave_date" required></label><label>END DATE<input type="date" name="leave_end_date" required></label><label class="check-label"><input type="checkbox" name="half_day" value="1"> HALF-DAY LEAVE (SINGLE-DAY APPLICATION ONLY)</label><label>SUPPORTING DOCUMENT (PDF, JPG, PNG · MAX 5 MB)<input type="file" name="support_document" accept="application/pdf,image/jpeg,image/png"></label><label>REASON<textarea name="reason" maxlength="250" rows="4" required placeholder="Explain your leave request..."></textarea></label><div class="form-actions"><button>SUBMIT APPLICATION</button></div></form></section><?php else:?>
<section data-leave-tab="credits"><p class="muted">Approved credit-eligible leave is deducted transactionally. Balances and changes are listed here.</p><div class="table-wrap"><table><tr><th>EMPLOYEE</th><th>DEPARTMENT</th><th>ALLOCATED</th><th>USED</th><th>REMAINING</th><th>UPDATE ALLOCATION</th></tr><?php foreach($creditRows as $r):?><tr><td><?=h($r['employee_code'].' · '.$r['full_name'])?></td><td><?=h($r['department'])?></td><td><?=h(number_format((float)$r['allocated'],2))?></td><td><?=h(number_format((float)$r['used'],2))?></td><td><?=h(number_format(max(0,(float)$r['allocated']-(float)$r['used']),2))?></td><td><form class="inline" method="post" action="action.php"><input type="hidden" name="action" value="leave_credit_update"><input type="hidden" name="employee_id" value="<?=$r['id']?>"><input class="credit-input" type="number" name="allocated" min="<?=$r['used']?>" step="0.5" value="<?=h($r['allocated'])?>" required><button class="small-button">SAVE</button></form></td></tr><?php endforeach;?><?php if(!$creditRows):?><tr><td colspan="6">No employees available.</td></tr><?php endif;?></table></div><h3>TRANSACTION HISTORY</h3><div class="table-wrap"><table><tr><th>DATE</th><th>EMPLOYEE</th><th>CHANGE</th><th>NOTE</th><th>ADMIN</th></tr><?php foreach($creditHistory as $r):?><tr><td><?=h($r['created_at'])?></td><td><?=h($r['employee_code'].' · '.$r['full_name'])?></td><td><?=h(number_format((float)$r['amount'],2))?></td><td><?=h($r['note'])?></td><td><?=h($r['admin_name']??'—')?></td></tr><?php endforeach;?><?php if(!$creditHistory):?><tr><td colspan="5">No leave credit transactions.</td></tr><?php endif;?></table></div></section>
<section data-leave-tab="types"><p class="muted">Configure credit deductions, document requirements, and attendance treatment when credits are unavailable.</p><form class="form-grid" method="post" action="action.php"><input type="hidden" name="action" value="leave_type_save"><input type="hidden" name="id" value="<?=h($typeEdit['id']??0)?>"><label>TYPE NAME<input name="name" maxlength="80" required value="<?=h($typeEdit['name']??'')?>"></label><label>INSUFFICIENT / UNPAID ATTENDANCE STATUS<select name="insufficient_status"><option value="ABSENT" <?=($typeEdit['insufficient_status']??'ABSENT')==='ABSENT'?'selected':''?>>ABSENT</option><option value="ON LEAVE" <?=($typeEdit['insufficient_status']??'')==='ON LEAVE'?'selected':''?>>ON LEAVE</option></select></label><label class="check-label"><input type="checkbox" name="deduct_credits" value="1" <?=!$typeEdit||$typeEdit['deduct_credits']?'checked':''?>> DEDUCT CREDITS</label><label class="check-label"><input type="checkbox" name="requires_document" value="1" <?=!empty($typeEdit['requires_document'])?'checked':''?>> SUPPORTING DOCUMENT REQUIRED</label><label class="check-label"><input type="checkbox" name="active" value="1" <?=!$typeEdit||$typeEdit['active']?'checked':''?>> ACTIVE</label><div class="form-actions"><button>SAVE LEAVE TYPE</button><?php if($typeEdit):?><a class="button secondary" href="dashboard.php?page=leave_types">CANCEL</a><?php endif;?></div></form><div class="table-wrap"><table><tr><th>TYPE</th><th>CREDITS</th><th>DOCUMENT</th><th>INSUFFICIENT POLICY</th><th>STATUS</th><th></th></tr><?php foreach($leaveTypeRows as $t):?><tr><td><?=h($t['name'])?></td><td><?=$t['deduct_credits']?'Deduct':'No deduction'?></td><td><?=$t['requires_document']?'Required':'Optional'?></td><td><?=h($t['insufficient_status'])?></td><td><?=$t['active']?'Active':'Inactive'?></td><td><a class="action-button" href="dashboard.php?page=leave_types&amp;edit=<?=$t['id']?>">EDIT</a></td></tr><?php endforeach;?><?php if(!$leaveTypeRows):?><tr><td colspan="6">No leave types configured.</td></tr><?php endif;?></table></div></section><?php endif;?></section>
<?php elseif($page==='schedules'):$edit=(int)($_GET['edit']??0);$scheduleEdit=$edit?(rows('SELECT * FROM work_schedules WHERE id=?',[$edit])[0]??null):null;$schedules=rows('SELECT w.*,(SELECT COUNT(*) FROM schedule_assignments a WHERE a.schedule_id=w.id) assignment_count FROM work_schedules w ORDER BY w.active DESC,w.name');$employees=rows("SELECT id,employee_code,full_name,department FROM employees WHERE status='active' ORDER BY full_name");$assignments=rows('SELECT a.*,w.name schedule_name,e.full_name employee_name,e.employee_code FROM schedule_assignments a JOIN work_schedules w ON w.id=a.schedule_id LEFT JOIN employees e ON e.id=a.employee_id ORDER BY a.effective_from DESC');$holidays=rows('SELECT * FROM holidays ORDER BY holiday_date DESC LIMIT 100');$scheduleHistory=rows('SELECT h.*,u.full_name admin_name FROM schedule_change_history h LEFT JOIN users u ON u.id=h.changed_by ORDER BY h.id DESC LIMIT 100');?><section class="content"><h2>SCHEDULE AND SHIFTING SETTINGS</h2><p class="muted">Create shift templates and assign schedules to employees or departments. Changes apply by effective date; historical attendance is not recalculated.</p><form class="form-grid" method="post" action="action.php" data-confirm-form="Save this schedule? Future attendance uses it only on its effective dates."><input type="hidden" name="action" value="schedule_save"><input type="hidden" name="id" value="<?=h($scheduleEdit['id']??0)?>"><label>SCHEDULE NAME<input name="name" required value="<?=h($scheduleEdit['name']??'')?>"></label><label>SHIFT TEMPLATE<select name="shift_type" id="shiftType"><?php foreach(['Morning','Afternoon','Night','Regular','Custom'] as $type):?><option value="<?=$type?>" <?=($scheduleEdit['shift_type']??'Regular')===$type?'selected':''?>><?=$type?> Shift</option><?php endforeach;?></select></label><label>TIME-IN<input class="schedule-in" type="time" name="time_in" required value="<?=h(substr($scheduleEdit['time_in']??'08:00',0,5))?>"></label><label>TIME-OUT<input class="schedule-out" type="time" name="time_out" required value="<?=h(substr($scheduleEdit['time_out']??'17:00',0,5))?>"></label><label>BREAK START<input type="time" name="break_start" value="<?=h(substr($scheduleEdit['break_start']??'',0,5))?>"></label><label>BREAK END<input type="time" name="break_end" value="<?=h(substr($scheduleEdit['break_end']??'',0,5))?>"></label><label>GRACE PERIOD (MINUTES)<input type="number" name="grace_minutes" min="0" max="600" value="<?=h($scheduleEdit['grace_minutes']??10)?>" required></label><label>WORKING DAYS<input name="working_days" value="<?=h($scheduleEdit['working_days']??'Monday-Friday')?>" placeholder="Monday,Tuesday,Wednesday,Thursday,Friday" required></label><label>EFFECTIVE START<input type="date" name="effective_start" value="<?=h($scheduleEdit['effective_start']??'')?>"></label><label>EFFECTIVE END<input type="date" name="effective_end" value="<?=h($scheduleEdit['effective_end']??'')?>"></label><label class="check-label"><input type="checkbox" name="active" value="1" <?=!$scheduleEdit||$scheduleEdit['active']?'checked':''?>> ACTIVE</label><div class="form-actions"><button>SAVE SCHEDULE</button><?php if($scheduleEdit):?><a class="button secondary" href="dashboard.php?page=schedules">CANCEL</a><?php endif;?></div></form><div class="table-wrap"><table><tr><th>SCHEDULE</th><th>SHIFT</th><th>TIME</th><th>GRACE</th><th>DAYS</th><th>EFFECTIVE</th><th>STATUS</th><th></th></tr><?php foreach($schedules as $s):?><tr><td><?=h($s['name'])?></td><td><?=h($s['shift_type'])?></td><td><?=h(fmt12($s['time_in']))?>–<?=h(fmt12($s['time_out']))?></td><td><?=h($s['grace_minutes'])?> min</td><td><?=h($s['working_days'])?></td><td><?=h($s['effective_start']??'Any')?> – <?=h($s['effective_end']??'Open')?></td><td><?=$s['active']?'Active':'Inactive'?></td><td><a class="action-button" href="dashboard.php?page=schedules&amp;edit=<?=$s['id']?>">EDIT</a><?php if(!$s['assignment_count']):?><form class="inline" method="post" action="action.php" data-confirm-form="Delete this unused schedule?"><input type="hidden" name="action" value="schedule_delete"><input type="hidden" name="id" value="<?=$s['id']?>"><button class="small-button">DELETE</button></form><?php endif;?></td></tr><?php endforeach;?></table></div><h3>ASSIGN SCHEDULE</h3><form class="form-grid" method="post" action="action.php"><input type="hidden" name="action" value="schedule_assign"><label>SCHEDULE<select name="schedule_id" required><option value="">Select schedule</option><?php foreach($schedules as $s):if($s['active']):?><option value="<?=$s['id']?>"><?=h($s['name'])?></option><?php endif;endforeach;?></select></label><label>EMPLOYEE (OPTIONAL)<select name="employee_id"><option value="">Use department instead</option><?php foreach($employees as $e):?><option value="<?=$e['id']?>"><?=h($e['employee_code'].' · '.$e['full_name'])?></option><?php endforeach;?></select></label><label>DEPARTMENT (OPTIONAL)<input name="department" placeholder="Required if no employee selected"></label><label>EFFECTIVE FROM<input type="date" name="effective_from" required></label><label>EFFECTIVE TO (OPTIONAL)<input type="date" name="effective_to"></label><div class="form-actions"><button>ASSIGN SCHEDULE</button></div></form><h3>SCHEDULE ASSIGNMENT HISTORY</h3><div class="table-wrap"><table><tr><th>SCHEDULE</th><th>ASSIGNEE</th><th>FROM</th><th>TO</th><th>UPDATE</th></tr><?php foreach($assignments as $a):?><tr><td><?=h($a['schedule_name'])?></td><td><?=h($a['employee_name']?$a['employee_code'].' · '.$a['employee_name']:'Department · '.$a['department'])?></td><td><?=h($a['effective_from'])?></td><td><?=h($a['effective_to']??'Current')?></td><td><?php if(!$a['effective_to']||$a['effective_to']>=date('Y-m-d')):?><form class="inline" method="post" action="action.php"><input type="hidden" name="action" value="schedule_end_assignment"><input type="hidden" name="id" value="<?=$a['id']?>"><input type="date" name="effective_to" value="<?=date('Y-m-d')?>" required><button class="small-button">END</button></form><?php endif;?></td></tr><?php endforeach;?><?php if(!$assignments):?><tr><td colspan="5">No schedule assignments.</td></tr><?php endif;?></table></div><h3>SCHEDULE CHANGE HISTORY</h3><div class="table-wrap"><table><tr><th>DATE</th><th>SCHEDULE</th><th>ADMIN</th><th>BEFORE</th><th>AFTER</th></tr><?php foreach($scheduleHistory as $history):?><tr><td><?=h($history['changed_at'])?></td><td><?=h($history['schedule_name'])?></td><td><?=h($history['admin_name']??'—')?></td><td><?=h($history['old_values']??'Created')?></td><td><?=h($history['new_values'])?></td></tr><?php endforeach;?><?php if(!$scheduleHistory):?><tr><td colspan="5">No schedule changes.</td></tr><?php endif;?></table></div><h3>HOLIDAYS</h3><form class="form-grid" method="post" action="action.php"><input type="hidden" name="action" value="holiday_save"><label>HOLIDAY DATE<input type="date" name="holiday_date" required></label><label>HOLIDAY NAME<input name="name" maxlength="120" required></label><div class="form-actions"><button>SAVE HOLIDAY</button></div></form><div class="table-wrap"><table><tr><th>DATE</th><th>HOLIDAY</th></tr><?php foreach($holidays as $holiday):?><tr><td><?=h($holiday['holiday_date'])?></td><td><?=h($holiday['name'])?></td></tr><?php endforeach;?></table></div></section>
<?php elseif($page==='account'): include __DIR__.'/account-page.php'; endif; ?>
<footer class="site-footer">© <?=date('Y')?> SMARTTRACK · RFID EMPLOYEE ATTENDANCE SYSTEM</footer></main></div><script type="application/json" id="dashboardActivity"><?=json_encode($recentDashboardActivity,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script><script src="dashboard-ui.js?v=20261214a" defer></script>
<div class="modal-backdrop" id="confirmModal" hidden><div class="confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmTitle"><h2 id="confirmTitle">PLEASE CONFIRM</h2><p id="confirmMessage">Are you sure?</p><div class="confirm-actions"><button type="button" class="cancel-button" id="confirmCancel">CANCEL</button><button type="button" class="confirm-button" id="confirmProceed">LOG OUT</button></div></div></div>
<script>
let pendingConfirm=null,pendingForm=null;const confirmModal=document.getElementById('confirmModal');document.querySelectorAll('[data-confirm]').forEach(link=>link.addEventListener('click',e=>{e.preventDefault();pendingConfirm=link.href;pendingForm=null;document.getElementById('confirmMessage').textContent=link.dataset.confirm;document.getElementById('confirmProceed').textContent='LOG OUT';confirmModal.hidden=false;document.getElementById('confirmProceed').focus();}));document.querySelectorAll('form[data-confirm-form]').forEach(form=>form.addEventListener('submit',e=>{e.preventDefault();pendingConfirm=null;pendingForm=form;document.getElementById('confirmMessage').textContent=form.dataset.confirmForm;document.getElementById('confirmProceed').textContent='CONFIRM';confirmModal.hidden=false;document.getElementById('confirmProceed').focus();}));document.getElementById('confirmCancel').addEventListener('click',()=>{confirmModal.hidden=true;pendingConfirm=null;pendingForm=null;});document.getElementById('confirmProceed').addEventListener('click',()=>{if(pendingConfirm)location.href=pendingConfirm;else if(pendingForm)pendingForm.submit();});confirmModal.addEventListener('click',e=>{if(e.target===confirmModal){confirmModal.hidden=true;pendingConfirm=null;pendingForm=null;}});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!confirmModal.hidden){confirmModal.hidden=true;pendingConfirm=null;pendingForm=null;}});
document.querySelectorAll('input[type="password"]').forEach(field=>{if(field.closest('.password-field'))return;const wrap=document.createElement('div');wrap.className='password-field';field.parentNode.insertBefore(wrap,field);wrap.appendChild(field);const btn=document.createElement('button');btn.type='button';btn.className='password-toggle';btn.setAttribute('aria-label','Show password');btn.setAttribute('aria-pressed','false');btn.title='Show password';btn.innerHTML='<img src="images/icons/eye.svg?v=20261214a" alt="">';btn.addEventListener('click',()=>{const show=field.type==='password';field.type=show?'text':'password';btn.querySelector('img').src=show?'images/icons/eye-off.svg?v=20261214a':'images/icons/eye.svg?v=20261214a';btn.setAttribute('aria-label',show?'Hide password':'Show password');btn.setAttribute('aria-pressed',String(show));btn.title=show?'Hide password':'Show password';});wrap.appendChild(btn);});
const appSidebar=document.getElementById('appSidebar'),sidebarToggle=document.getElementById('sidebarToggle'),sidebarMenu=document.getElementById('sidebarMenu'),mobileNavigation=window.matchMedia('(max-width: 780px)');function setSidebarOpen(open){appSidebar.classList.toggle('is-open',open);sidebarToggle.setAttribute('aria-expanded',String(open));}sidebarToggle.addEventListener('click',()=>setSidebarOpen(!appSidebar.classList.contains('is-open')));sidebarMenu.querySelectorAll('a').forEach(link=>link.addEventListener('click',()=>{if(mobileNavigation.matches)setSidebarOpen(false);}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&mobileNavigation.matches&&appSidebar.classList.contains('is-open')){setSidebarOpen(false);sidebarToggle.focus();}});window.addEventListener('resize',()=>{if(!mobileNavigation.matches)setSidebarOpen(false);});
<?php if(in_array($page,['rfid','settings'],true)&&$admin):?>
const mainClockOpts={hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true};
function updateMainRfidClock(){
    const now=new Date();
    document.getElementById('mainRfidDate').textContent=now.toLocaleDateString('en-PH',{weekday:'long',year:'numeric',month:'long',day:'2-digit'});
    document.getElementById('mainRfidTime').textContent=now.toLocaleTimeString('en-PH',mainClockOpts);
}
updateMainRfidClock();
setInterval(updateMainRfidClock,1000);
let buffer='',lastKey=0;
document.addEventListener('keydown',e=>{
    const scannerPanel=document.getElementById('scanInput')?.closest('[role="tabpanel"]');
    if(scannerPanel?.hidden||e.ctrlKey||e.altKey||e.metaKey)return;
    const now=Date.now();
    if(now-lastKey>180)buffer='';
    lastKey=now;
    if(e.key==='Enter'){
        if(buffer){sendScan(buffer);buffer='';}
        e.preventDefault();
    }else if(e.key.length===1){
        buffer+=e.key;
        e.preventDefault();
    }
});
async function sendScan(card){
    const input=document.getElementById('scanInput'),status=document.getElementById('scanStatus'),details=document.getElementById('scanDetails');
    input.value='*'.repeat(Math.max(0,card.length-3))+card.slice(-3);
    status.textContent='PROCESSING SCAN';
    details.textContent='';
    try{
        const response=await fetch('scan.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':<?=json_encode($_SESSION['csrf_token'])?>},body:'card_number='+encodeURIComponent(card)});
        const result=await response.json();
        status.textContent=result.message;
        if(result.success)details.innerHTML='<h4>EMPLOYEE DETAILS</h4><p><b>EMPLOYEE ID:</b> '+safe(result.employee.employee_code)+'</p><p><b>NAME:</b> '+safe(result.employee.full_name)+'</p><p><b>DEPARTMENT:</b> '+safe(result.employee.department)+'</p><p><b>SCHEDULE:</b> '+safe(result.schedule)+' · '+safe(result.scheduled_time_in)+'–'+safe(result.scheduled_time_out)+'</p><p><b>ATTENDANCE:</b> '+safe(result.attendance_status)+'</p>';
    }catch(error){
        status.textContent='SCAN FAILED. CHECK DATABASE.';
    }
}
function safe(value){return String(value).replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));}
<?php endif;?>
<?php if($page==='schedules'):?>const templateTimes={Morning:['06:00','14:00'],Afternoon:['14:00','22:00'],Night:['22:00','06:00'],Regular:['08:00','17:00']};document.getElementById('shiftType').addEventListener('change',e=>{const values=templateTimes[e.target.value];if(values){document.querySelector('.schedule-in').value=values[0];document.querySelector('.schedule-out').value=values[1];}});<?php endif;?>
</script></body></html><?php
$rendered=ob_get_clean();
$csrf=h($_SESSION['csrf_token']);
$rendered=preg_replace_callback('/<form\b(?=[^>]*\bmethod\s*=\s*(["\'])post\1)[^>]*>/i',function($match)use($csrf){return $match[0].'<input type="hidden" name="csrf_token" value="'.$csrf.'">';},$rendered);
echo $rendered;
?>
