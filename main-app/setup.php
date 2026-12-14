<?php
require_once __DIR__.'/session_bootstrap.php';
startSecureSession();
require_once __DIR__.'/db.php';

if(countRows('SELECT COUNT(*) FROM users')>0){
    header('Location:index.php');
    exit;
}

if(empty($_SESSION['setup_csrf']))$_SESSION['setup_csrf']=bin2hex(random_bytes(32));
$error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(empty($_SESSION['setup_csrf'])||!hash_equals($_SESSION['setup_csrf'],(string)($_POST['csrf_token']??''))){
        $error='The setup session expired. Refresh and try again.';
    }else{
        $name=trim($_POST['full_name']??'');
        $username=trim($_POST['username']??'');
        $password=(string)($_POST['password']??'');
        $confirm=(string)($_POST['confirm_password']??'');
        if(!$name||strlen($name)>120||!$username||strlen($username)>50){
            $error='Enter a name and username.';
        }elseif(strlen($password)<10){
            $error='Password must be at least 10 characters.';
        }elseif(!hash_equals($password,$confirm)){
            $error='Passwords do not match.';
        }else{
            try{
                $pdo->beginTransaction();
                $lock=$pdo->query('SELECT COUNT(*) FROM users FOR UPDATE')->fetchColumn();
                if((int)$lock>0)throw new Exception('An administrator account already exists.');
                $s=$pdo->prepare("INSERT INTO users(username,password_hash,role,full_name,status) VALUES(?,?,'admin',?, 'active')");
                $s->execute([$username,password_hash($password,PASSWORD_DEFAULT),$name]);
                $adminId=(int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([$adminId,'first_admin_created','Initial administrator account created']);
                $pdo->commit();
                unset($_SESSION['setup_csrf']);
                session_regenerate_id(true);
                $_SESSION['user_id']=$adminId;
                $_SESSION['username']=$username;
                $_SESSION['role']='admin';
                $_SESSION['full_name']=$name;
                $_SESSION['csrf_token']=bin2hex(random_bytes(32));
                $_SESSION['last_activity']=time();
                header('Location:dashboard.php');
                exit;
            }catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                $error=($e instanceof PDOException)?'Unable to create the administrator account. The username may already be in use.':'Unable to create the administrator account.';
            }
        }
    }
}
$siteLogo=siteLogoPath();
$siteLogoVersion=(string)filemtime(__DIR__.'/'.$siteLogo);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Create SmartTrack Administrator</title>
    <link rel="icon" href="<?=h($siteLogo)?>?v=<?=h($siteLogoVersion)?>">
    <link rel="stylesheet" href="style.css?v=20261214b">
</head>
<body class="login-page">
<main class="login-card">
    <img class="logo" src="<?=h($siteLogo)?>?v=<?=h($siteLogoVersion)?>" alt="SmartTrack">
    <h1>FIRST-TIME SETUP</h1>
    <p class="muted center">Create the initial administrator account.</p>
    <?php if($error):?><p class="notice"><?=h($error)?></p><?php endif;?>
    <form method="post" action="setup.php" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?=h($_SESSION['setup_csrf'])?>">
        <label for="setupName">Full name</label>
        <input id="setupName" name="full_name" maxlength="120" required autocomplete="name">
        <label for="setupUsername">Username</label>
        <input id="setupUsername" name="username" maxlength="50" required autocomplete="username">
        <label for="setupPassword">Password</label>
        <div class="password-field">
            <input id="setupPassword" type="password" name="password" minlength="10" required autocomplete="new-password">
            <button class="password-toggle" type="button" data-toggle-password="setupPassword" aria-label="Show password" title="Show password" aria-pressed="false"><img src="images/icons/eye.svg?v=20261214a" alt=""></button>
        </div>
        <label for="setupConfirm">Confirm password</label>
        <div class="password-field">
            <input id="setupConfirm" type="password" name="confirm_password" minlength="10" required autocomplete="new-password">
            <button class="password-toggle" type="button" data-toggle-password="setupConfirm" aria-label="Show password" title="Show password" aria-pressed="false"><img src="images/icons/eye.svg?v=20261214a" alt=""></button>
        </div>
        <button type="submit">CREATE ADMINISTRATOR</button>
    </form>
</main>
<footer class="site-footer login-footer">© <?=date('Y')?> SMARTTRACK · RFID EMPLOYEE ATTENDANCE SYSTEM</footer>
<script>
document.querySelectorAll('[data-toggle-password]').forEach(btn=>btn.addEventListener('click',()=>{
    const field=document.getElementById(btn.dataset.togglePassword);
    const show=field.type==='password';
    field.type=show?'text':'password';
    btn.querySelector('img').src=show?'images/icons/eye-off.svg?v=20261214a':'images/icons/eye.svg?v=20261214a';
    btn.setAttribute('aria-label',show?'Hide password':'Show password');
    btn.setAttribute('aria-pressed',String(show));
    btn.title=show?'Hide password':'Show password';
}));
</script>
</body>
</html>
