<?php
require_once __DIR__.'/session_bootstrap.php';
startSecureSession();
$_SESSION['login_error']='Employee accounts are created by an administrator.';
header('Location:index.php');
exit;
