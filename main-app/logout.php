<?php
require_once 'session_bootstrap.php';
startSecureSession();
if($_SERVER['REQUEST_METHOD']!=='POST'||empty($_SESSION['csrf_token'])||!hash_equals($_SESSION['csrf_token'],(string)($_POST['csrf_token']??''))){
    http_response_code(403);
    exit('Invalid logout request.');
}
$_SESSION=[];
session_destroy();
header('Location:index.php');
exit;
