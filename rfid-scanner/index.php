<?php
require_once __DIR__.'/../main-app/session_bootstrap.php';
startSecureSession('smarttrack_rfid_session');
require 'db.php';
if ($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['logout'])) {
    if(empty($_SESSION['scanner_csrf_token'])||!hash_equals($_SESSION['scanner_csrf_token'],(string)($_POST['csrf_token']??''))){
        http_response_code(403);exit('Invalid logout request.');
    }
    $_SESSION=[];session_destroy();header('Location:index.php');exit;
}
$error='';
if (isset($_SESSION['scanner_admin'])) {
    $active=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND status='active' LIMIT 1");
    $active->execute([$_SESSION['scanner_admin']]);
    if(!$active->fetchColumn()){$_SESSION=[];session_destroy();header('Location:index.php');exit;}
    if(empty($_SESSION['scanner_last_activity']))$_SESSION['scanner_last_activity']=time();
    if((time()-(int)$_SESSION['scanner_last_activity'])>1800){$_SESSION=[];session_destroy();header('Location:index.php');exit;}
    $_SESSION['scanner_last_activity']=time();
}
if (!isset($_SESSION['scanner_admin'])&&empty($_SESSION['scanner_login_csrf']))$_SESSION['scanner_login_csrf']=bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD']==='POST' && !isset($_SESSION['scanner_admin'])) {
    if(empty($_SESSION['scanner_login_csrf'])||!hash_equals($_SESSION['scanner_login_csrf'],(string)($_POST['csrf_token']??''))){
        $error='The login session expired. Please try again.';
    }else{
    $now=time();
    if(!empty($_SESSION['scanner_lock_until'])&&$_SESSION['scanner_lock_until']>$now){
        $wait=ceil(($_SESSION['scanner_lock_until']-$now)/60);
        $error='Too many failed attempts. Try again in '.$wait.' minute(s).';
    }else{
    if(!empty($_SESSION['scanner_lock_until'])&&$_SESSION['scanner_lock_until']<= $now)unset($_SESSION['scanner_lock_until'],$_SESSION['scanner_failures']);
    $u=trim($_POST['username']??''); $pw=$_POST['password']??'';
    $s=$pdo->prepare("SELECT id,username,password_hash,role,full_name FROM users WHERE username=? AND status='active' AND role='admin' LIMIT 1");
    $s->execute([$u]); $a=$s->fetch();
    if ($a && password_verify($pw,$a['password_hash'])) { $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$a['id']]);$pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([$a['id'],'login_success','RFID scanner login']);unset($_SESSION['scanner_failures'],$_SESSION['scanner_lock_until'],$_SESSION['scanner_login_csrf']);session_regenerate_id(true); $_SESSION['scanner_admin']=$a['id']; $_SESSION['scanner_name']=$a['full_name']; header('Location:index.php'); exit; }
    $_SESSION['scanner_failures']=((int)($_SESSION['scanner_failures']??0))+1;
    $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(NULL,?,?)')->execute(['login_failed','RFID scanner username: '.substr($u,0,80)]);
    if($_SESSION['scanner_failures']>=5){$_SESSION['scanner_lock_until']=$now+15*60;$error='Too many failed attempts. Try again in 15 minutes.';}else{$error='Admin login is incorrect.';}
    }
    }
}
if (!isset($_SESSION['scanner_admin'])):
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SmartTrack RFID Scanner Login</title><link rel="icon" type="image/png" href="images/logo.png?v=<?=filemtime(__DIR__.'/images/logo.png')?>"><link rel="stylesheet" href="style.css?v=20261214b"></head><body class="login">
<main class="loginbox"><img src="images/logo.png" alt="SmartTrack"><h1>RFID SCANNER</h1><p>Administrator access</p>
<?php if($error):?><div class="error" role="alert"><strong>Error:</strong> <?=h($error)?></div><?php endif;?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['scanner_login_csrf'])?>"><label for="scannerUsername">USERNAME</label><input id="scannerUsername" name="username" required autofocus autocomplete="username"><label for="scannerPassword">PASSWORD</label><div class="password-field"><input id="scannerPassword" name="password" type="password" required autocomplete="current-password"><button class="password-toggle" type="button" data-toggle-password="scannerPassword" aria-label="Show password" title="Show password" aria-pressed="false"><img src="images/icons/eye.svg?v=20261214a" alt=""></button></div><button type="submit">LOG IN</button></form></main>
<footer class="scanner-footer">© <?=date('Y')?> SMARTTRACK · RFID EMPLOYEE ATTENDANCE SYSTEM</footer>
<script>document.querySelectorAll('[data-toggle-password]').forEach(btn=>btn.addEventListener('click',()=>{const field=document.getElementById(btn.dataset.togglePassword);const show=field.type==='password';field.type=show?'text':'password';btn.querySelector('img').src=show?'images/icons/eye-off.svg?v=20261214a':'images/icons/eye.svg?v=20261214a';btn.setAttribute('aria-label',show?'Hide password':'Show password');btn.setAttribute('aria-pressed',String(show));btn.title=show?'Hide password':'Show password';}));</script></body></html>
<?php exit; endif; ?>
<?php if(empty($_SESSION['scanner_csrf_token']))$_SESSION['scanner_csrf_token']=bin2hex(random_bytes(32)); ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SmartTrack RFID Scanner</title><link rel="icon" type="image/png" href="images/logo.png?v=<?=filemtime(__DIR__.'/images/logo.png')?>"><link rel="stylesheet" href="style.css?v=20261214b"></head><body class="scanner-page">
<header class="scanner-header">
  <div class="scanner-brand"><img src="images/logo.png" alt="SmartTrack logo"></div>
  <div class="scanner-user-block"><span class="scanner-admin"><?=h($_SESSION['scanner_name'])?> <b>· ADMIN</b></span></div>
  <form id="scannerLogoutForm" method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['scanner_csrf_token'])?>"><input type="hidden" name="logout" value="1"><button class="scanner-logout" type="submit"><img src="images/icons/logout.svg" alt="">LOG OUT</button></form>
</header>
<main class="scanner-main">
  <section class="scan-card">
    <h2>RFID Card Reader</h2>
    <p>Scan a registered employee card using the USB RFID reader.</p>
    <div class="scanner-live-clock"><span id="liveDate"><?=date('l, F d, Y')?></span><strong id="liveTime">--:--:--</strong></div>
    <label for="maskedCard">Scanned RFID</label>
    <input id="maskedCard" readonly aria-label="Masked scanned card number" placeholder="Waiting for card scan">
    <p id="status" class="scan-status" role="status">READY TO SCAN</p>
    <p id="recent" class="recent-scan" aria-live="polite" hidden></p>
    <div id="details" class="details"></div>
  </section>
  <button class="manual-attendance-trigger" id="manualAttendanceTrigger" type="button">Manual Attendance</button>
</main>
<footer class="scanner-footer">© <?=date('Y')?> SMARTTRACK · RFID EMPLOYEE ATTENDANCE SYSTEM</footer>
<div class="modal-backdrop" id="confirmModal" hidden><div class="confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmTitle"><h2 id="confirmTitle">PLEASE CONFIRM</h2><p id="confirmMessage">Are you sure?</p><div class="confirm-actions"><button type="button" class="cancel-button" id="confirmCancel">CANCEL</button><button type="button" class="confirm-button" id="confirmProceed">LOG OUT</button></div></div></div>
<div class="modal-backdrop" id="manualAttendanceModal" hidden><form class="confirm-dialog manual-attendance-dialog" id="manualAttendanceForm" role="dialog" aria-modal="true" aria-labelledby="manualAttendanceTitle"><h2 id="manualAttendanceTitle">MANUAL ATTENDANCE</h2><p>Record attendance when the RFID reader is unavailable. Confirm your administrator password and provide a reason.</p><label for="manualRfidUid">EMPLOYEE RFID UID</label><input id="manualRfidUid" name="rfid_uid" maxlength="100" required autocomplete="off"><label for="manualReason">REASON FOR MANUAL ENTRY</label><input id="manualReason" name="reason" maxlength="250" required placeholder="e.g. RFID reader unavailable"><label for="manualPassword">CONFIRM ADMINISTRATOR PASSWORD</label><input id="manualPassword" name="password" type="password" required autocomplete="current-password"><p id="manualAttendanceFeedback" class="manual-attendance-feedback" role="status" aria-live="polite"></p><div class="confirm-actions"><button type="button" class="cancel-button" id="manualAttendanceCancel">CANCEL</button><button type="submit" class="confirm-button" id="manualAttendanceSubmit">RECORD ATTENDANCE</button></div></form></div>
<script>
const clockOptions={hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true};function updateClock(){const now=new Date();document.getElementById('liveDate').textContent=now.toLocaleDateString('en-PH',{weekday:'long',year:'numeric',month:'long',day:'2-digit'});document.getElementById('liveTime').textContent=now.toLocaleTimeString('en-PH',clockOptions);}updateClock();setInterval(updateClock,1000);
let pendingConfirm=null;const modal=document.getElementById('confirmModal');const logoutForm=document.getElementById('scannerLogoutForm');logoutForm.addEventListener('submit',e=>{e.preventDefault();pendingConfirm='logout';document.getElementById('confirmMessage').textContent='Are you sure you want to log out?';modal.hidden=false;document.getElementById('confirmProceed').focus();});document.getElementById('confirmCancel').addEventListener('click',()=>{modal.hidden=true;pendingConfirm=null;});document.getElementById('confirmProceed').addEventListener('click',()=>{if(pendingConfirm==='logout')logoutForm.submit();});modal.addEventListener('click',e=>{if(e.target===modal){modal.hidden=true;pendingConfirm=null;}});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!modal.hidden){modal.hidden=true;pendingConfirm=null;}});
let buffer='',lastKey=0;document.addEventListener('keydown',e=>{if(e.ctrlKey||e.altKey||e.metaKey||!document.getElementById('manualAttendanceModal').hidden||!document.getElementById('confirmModal').hidden)return;if(e.target instanceof HTMLElement&&e.target.matches('input,textarea,select,[contenteditable="true"]'))return;const now=Date.now();if(now-lastKey>180)buffer='';lastKey=now;if(e.key==='Enter'){const card=buffer.trim();buffer='';if(card.length>0)sendCard(card);e.preventDefault();return;}if(e.key.length===1){buffer+=e.key;e.preventDefault();}});
async function sendCard(card){
    document.getElementById('maskedCard').value='•'.repeat(Math.max(0,card.length-3))+card.slice(-3);
    setScanStatus('PROCESSING','processing');
    document.getElementById('details').textContent='';
    try{
        const response=await fetch('scan.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':<?=json_encode($_SESSION['scanner_csrf_token'])?>},body:'card='+encodeURIComponent(card)});
        const data=await response.json();
        const successfulScan=response.ok&&data.success===true;
        setScanStatus(data.message,successfulScan?'success':'error');
        const recent=document.getElementById('recent');
        recent.dataset.state=successfulScan?'success':'error';
        recent.textContent=successfulScan?data.employee.full_name+' · '+data.attendance_status:'';
        recent.hidden=!successfulScan;
        if(successfulScan){
            const d=data.employee;
            document.getElementById('details').innerHTML='<p><b>EMPLOYEE ID:</b> '+safe(d.employee_code)+'</p><p><b>NAME:</b> '+safe(d.full_name)+'</p><p><b>DEPARTMENT:</b> '+safe(d.department)+'</p><p><b>SCHEDULE:</b> '+safe(data.schedule)+' · '+safe(data.scheduled_time_in)+'–'+safe(data.scheduled_time_out)+'</p><p><b>TIME IN:</b> '+safe(data.time_in||'—')+'</p><p><b>TIME OUT:</b> '+safe(data.time_out||'—')+'</p><p><b>STATUS:</b> '+safe(data.attendance_status||'—')+'</p>';
        }
    }catch(err){
        setScanStatus('Unable to process the card. Check the connection and try again.','error');
    }
}
function setScanStatus(message,state){const status=document.getElementById('status');status.dataset.state=state;status.textContent=state==='error'?'Error: '+message:message;}
function safe(v){return String(v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));}
</script>
<script>
const manualModal=document.getElementById('manualAttendanceModal');const manualForm=document.getElementById('manualAttendanceForm');const manualTrigger=document.getElementById('manualAttendanceTrigger');const manualFeedback=document.getElementById('manualAttendanceFeedback');const manualSubmit=document.getElementById('manualAttendanceSubmit');
function setManualFeedback(message,state=''){manualFeedback.dataset.state=state;manualFeedback.textContent=state==='error'?'Error: '+message:message;}
function closeManualAttendance(){manualModal.hidden=true;setManualFeedback('');manualTrigger.focus();}
manualTrigger.addEventListener('click',()=>{setManualFeedback('');manualModal.hidden=false;document.getElementById('manualRfidUid').focus();});
document.getElementById('manualAttendanceCancel').addEventListener('click',closeManualAttendance);
manualModal.addEventListener('click',event=>{if(event.target===manualModal)closeManualAttendance();});
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!manualModal.hidden)closeManualAttendance();});
manualForm.addEventListener('submit',async event=>{
    event.preventDefault();
    if(!manualForm.reportValidity())return;
    manualSubmit.disabled=true;
    setManualFeedback('Recording attendance…','processing');
    try{
        const response=await fetch('manual.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':<?=json_encode($_SESSION['scanner_csrf_token'])?>},body:new URLSearchParams(new FormData(manualForm)).toString()});
        const data=await response.json();
        if(!response.ok||!data.success){
            setManualFeedback(data.message||'Manual attendance could not be recorded.','error');
            return;
        }
        const employee=data.employee;
        const uid=manualForm.elements.rfid_uid.value.trim();
        document.getElementById('maskedCard').value='•'.repeat(Math.max(0,uid.length-3))+uid.slice(-3);
        setScanStatus(data.message,'success');
        const recent=document.getElementById('recent');
        recent.textContent=employee.full_name+' · '+data.attendance_status;
        recent.hidden=false;
        document.getElementById('details').innerHTML='<p><b>EMPLOYEE ID:</b> '+safe(employee.employee_code)+'</p><p><b>NAME:</b> '+safe(employee.full_name)+'</p><p><b>DEPARTMENT:</b> '+safe(employee.department)+'</p><p><b>SCHEDULE:</b> '+safe(data.schedule)+' · '+safe(data.scheduled_time_in)+'–'+safe(data.scheduled_time_out)+'</p><p><b>TIME IN:</b> '+safe(data.time_in||'—')+'</p><p><b>TIME OUT:</b> '+safe(data.time_out||'—')+'</p><p><b>STATUS:</b> '+safe(data.attendance_status||'—')+'</p>';
        manualForm.reset();
        closeManualAttendance();
    }catch(error){
        setManualFeedback('Manual attendance request failed. Check the connection and try again.','error');
    }finally{
        manualSubmit.disabled=false;
    }
});
</script></body></html>
