<?php
require_once __DIR__.'/session_bootstrap.php';
startSecureSession();
require 'db.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location:index.php');exit;}
if(empty($_SESSION['login_csrf_token'])||!hash_equals($_SESSION['login_csrf_token'],(string)($_POST['csrf_token']??''))){
    $_SESSION['login_error']='The login session expired. Please try again.';
    header('Location:index.php');
    exit;
}
$now=time();
if(!empty($_SESSION['login_lock_until'])&&$_SESSION['login_lock_until']>$now){
    $wait=ceil(($_SESSION['login_lock_until']-$now)/60);
    $_SESSION['login_error']='Too many failed attempts. Try again in '.$wait.' minute(s).';
    header('Location:index.php');
    exit;
}
if(!empty($_SESSION['login_lock_until'])&&$_SESSION['login_lock_until']<= $now){
    unset($_SESSION['login_lock_until'],$_SESSION['login_failures']);
}
$username=trim($_POST['username']??'');
$password=(string)($_POST['password']??'');
$s=$pdo->prepare("SELECT * FROM users WHERE username=? AND status='active' LIMIT 1");
$s->execute([$username]);
$u=$s->fetch();
if($u&&password_verify($password,$u['password_hash'])){
    $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$u['id']]);
    auditLog('login_success','Main application login',$u['id']);
    unset($_SESSION['login_failures'],$_SESSION['login_lock_until'],$_SESSION['login_csrf_token']);
    session_regenerate_id(true);
    $_SESSION['user_id']=$u['id'];
    $_SESSION['username']=$u['username'];
    $_SESSION['role']=$u['role'];
    $_SESSION['full_name']=$u['full_name'];
    header('Location:dashboard.php');
    exit;
}
$_SESSION['login_failures']=((int)($_SESSION['login_failures']??0))+1;
auditLog('login_failed','Username: '.substr($username,0,80));
if($_SESSION['login_failures']>=5){
    $_SESSION['login_lock_until']=$now+15*60;
    $_SESSION['login_error']='Too many failed attempts. Try again in 15 minutes.';
}else{
    $_SESSION['login_error']='Invalid username or password.';
}
header('Location:index.php');
exit;
