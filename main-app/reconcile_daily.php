<?php
if(PHP_SAPI!=='cli'){
    http_response_code(404);
    exit('Not found.');
}

require_once __DIR__.'/db.php';
$arguments=$argv??[];
if(count($arguments)>2){
    fwrite(STDERR,"Usage: php reconcile_daily.php [YYYY-MM-DD]\n");
    exit(2);
}
$targetDate=$arguments[1]??(new DateTimeImmutable('yesterday'))->format('Y-m-d');

try{
    $created=reconcileAttendanceDate($targetDate,null);
    fwrite(STDOUT,$targetDate.': '.$created." attendance records created or already up to date.\n");
}catch(Throwable $e){
    error_log('SmartTrack scheduled attendance reconciliation failed: '.$e->getMessage());
    fwrite(STDERR,'Attendance reconciliation failed: '.$e->getMessage()."\n");
    exit(1);
}
?>
