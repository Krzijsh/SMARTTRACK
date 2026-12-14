<?php
function startSecureSession($name='smarttrack_session'){
    if(session_status()===PHP_SESSION_ACTIVE)return;
    session_name($name);
    session_set_cookie_params([
        'lifetime'=>0,
        'path'=>'/',
        'domain'=>'',
        'secure'=>!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off',
        'httponly'=>true,
        'samesite'=>'Lax'
    ]);
    session_start();
}
