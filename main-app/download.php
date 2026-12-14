<?php
require 'auth.php';
$leaveId=(int)($_GET['leave']??0);
$sql='SELECT l.support_document,e.user_id FROM leave_requests l JOIN employees e ON e.id=l.employee_id WHERE l.id=?';
$s=$pdo->prepare($sql);$s->execute([$leaveId]);$record=$s->fetch();
if(!$record||!$record['support_document']||($_SESSION['role']!=='admin'&&(int)$record['user_id']!==(int)$_SESSION['user_id'])){http_response_code(404);exit('Attachment not found.');}
$relative=$record['support_document'];
if(!preg_match('#^leave_docs/[a-f0-9]{32}\.(pdf|jpg|png)$#',$relative)){http_response_code(404);exit('Attachment not found.');}
$path=__DIR__.'/uploads/'.$relative;
if(!is_file($path)){http_response_code(404);exit('Attachment not found.');}
$extension=strtolower(pathinfo($path,PATHINFO_EXTENSION));
$types=['pdf'=>'application/pdf','jpg'=>'image/jpeg','png'=>'image/png'];
header('Content-Type: '.$types[$extension]);
header('Content-Disposition: inline; filename="leave-attachment.'.$extension.'"');
header('X-Content-Type-Options: nosniff');
readfile($path);
?>
