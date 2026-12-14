<?php
require_once __DIR__.'/session_bootstrap.php';
startSecureSession();
require_once 'db.php';
if(!isset($_SESSION['user_id'])){header('Location:index.php');exit;}
$auth=$pdo->prepare("SELECT username,role,full_name,status FROM users WHERE id=? LIMIT 1");
$auth->execute([$_SESSION['user_id']]);$currentUser=$auth->fetch();
if(!$currentUser||$currentUser['status']!=='active'){$_SESSION=[];session_destroy();header('Location:index.php');exit;}
$_SESSION['username']=$currentUser['username'];$_SESSION['role']=$currentUser['role'];$_SESSION['full_name']=$currentUser['full_name'];
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
if(empty($_SESSION['last_activity']))$_SESSION['last_activity']=time();
if((time()-(int)$_SESSION['last_activity'])>1800){$_SESSION=[];session_destroy();header('Location:index.php');exit;}
$_SESSION['last_activity']=time();
function adminOnly(){if(($_SESSION['role']??'')!=='admin'){http_response_code(403);exit('Access denied.');}}
?>
