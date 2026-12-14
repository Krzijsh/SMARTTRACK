<?php
require 'auth.php';
adminOnly();
require_once __DIR__.'/reporting.php';
$siteLogo=siteLogoPath();
$siteLogoVersion=(string)filemtime(__DIR__.'/'.$siteLogo);

$filters=attendanceReportFilters($_GET);
$report=attendanceReportData($filters);
$records=$report['records'];
$netTotal=0;
foreach($records as $record){
    $netTotal+=attendanceReportDuration($record,$report['events'][(int)$record['attendance_id']]??[])['net_worked_minutes'];
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SmartTrack Attendance Report</title>
    <link rel="icon" href="<?=h($siteLogo)?>?v=<?=h($siteLogoVersion)?>">
    <style>
        :root{font-family:Arial,Helvetica,sans-serif;color:#203746;background:#f4f7f9;font-size:14px}
        body{max-width:1400px;margin:24px auto;padding:0 20px}
        h1{margin:0;color:#173b56;font-size:24px}
        .period{margin:7px 0 20px;color:#526977}
        .actions{display:flex;align-items:center;gap:12px;margin:0 0 18px}
        button{min-height:38px;padding:8px 16px;border:0;border-radius:4px;background:#254f70;color:#fff;font-weight:700;cursor:pointer}
        .hint{color:#526977;font-size:13px}
        .summary{display:flex;gap:12px;margin:0 0 18px}
        .summary div{flex:1;padding:12px 14px;border:1px solid #d5e0e8;border-radius:4px;background:#fff}
        .summary small{display:block;color:#526977}
        .summary strong{display:block;margin-top:5px;color:#173b56;font-size:18px}
        .table-wrap{overflow-x:auto;border:1px solid #d5e0e8;background:#fff}
        table{width:100%;border-collapse:collapse;font-size:12px}
        th{padding:9px 8px;background:#254f70;color:#fff;text-align:left;white-space:nowrap}
        td{padding:8px;border-bottom:1px solid #e5edf2;vertical-align:top}
        tbody tr:nth-child(even){background:#f8fbfd}
        small{display:block;margin-top:3px;color:#526977}
        .events{min-width:190px}
        .event{display:block;margin:0 0 3px}
        .empty{text-align:center;color:#526977}
        @page{size:landscape;margin:12mm}
        @media print{
            :root{background:#fff;font-size:10px}
            body{max-width:none;margin:0;padding:0}
            .no-print{display:none!important}
            .summary div,.table-wrap{border-color:#b9c9d4}
            table{font-size:8.5px}
            th,td{padding:5px}
            .events{min-width:0}
            tr{break-inside:avoid}
        }
        @media(max-width:700px){
            body{margin:14px auto;padding:0 10px}
            .summary{flex-direction:column}
        }
    </style>
</head>
<body>
    <header>
        <h1>SMARTTRACK — Attendance Report</h1>
        <p class="period">Period: <?=h(date('M j, Y',strtotime($filters['from'])))?> to <?=h(date('M j, Y',strtotime($filters['to'])))?> · Generated <?=h(date('M j, Y g:i A'))?></p>
    </header>
    <div class="actions no-print">
        <button type="button" data-print-report>Print / Save PDF</button>
        <span class="hint">In the print dialog, choose “Save as PDF” for a PDF copy.</span>
    </div>
    <div class="summary">
        <div><small>Attendance records</small><strong><?=count($records)?></strong></div>
        <div><small>Net worked time</small><strong><?=h(formatAttendanceDuration($netTotal))?></strong></div>
        <div><small>Filters</small><strong><?=h($filters['department']?:'All departments')?></strong><?php if($filters['employee_id']):?><small>Employee ID filter: <?=h($filters['employee_id'])?></small><?php endif;?></div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Employee</th><th>Date</th><th>Schedule</th><th>Time in</th><th>Time out</th><th>Gross</th><th>Break</th><th>Lunch</th><th>Net worked</th><th>Status</th><th>Event history</th></tr>
            </thead>
            <tbody>
                <?php foreach($records as $record):
                    $events=$report['events'][(int)$record['attendance_id']]??[];
                    $duration=attendanceReportDuration($record,$events);
                ?>
                    <tr>
                        <td><?=h($record['full_name'])?><small><?=h($record['employee_code'].' · '.$record['department'])?></small></td>
                        <td><?=h($record['attendance_date'])?></td>
                        <td><?=h($record['schedule_name_snapshot']?:'Not recorded')?><small><?php if($record['scheduled_time_in']&&$record['scheduled_time_out']):?><?=h(fmt12($record['scheduled_time_in']))?>–<?=h(fmt12($record['scheduled_time_out']))?><?php else:?>Shift hours unavailable<?php endif;?></small></td>
                        <td><?=h($record['time_in']?fmt12($record['time_in']):'—')?></td>
                        <td><?=h($record['time_out']?fmt12($record['time_out']):'—')?></td>
                        <td><?=h(formatAttendanceDuration($duration['gross_minutes']))?></td>
                        <td><?=h(formatAttendanceDuration($duration['break_minutes']))?></td>
                        <td><?=h(formatAttendanceDuration($duration['lunch_minutes']))?></td>
                        <td><?=h(formatAttendanceDuration($duration['net_worked_minutes']))?></td>
                        <td><?=h($record['attendance_status'])?><small><?=h($record['late_status'])?></small></td>
                        <td class="events"><?php if($events):foreach($events as $event):?><span class="event"><?=h(date('M j g:i A',strtotime($event['created_at'])))?> <?=h($event['event_type'])?> [<?=h($event['source'])?>]<?=!empty($event['admin_name'])?' by '.h($event['admin_name']):''?><?=!empty($event['reason'])?' · '.h($event['reason']):''?></span><?php endforeach;else:?>No events recorded<?php endif;?></td>
                    </tr>
                <?php endforeach;?>
                <?php if(!$records):?><tr><td class="empty" colspan="11">No attendance records were found for these filters.</td></tr><?php endif;?>
            </tbody>
        </table>
    </div>
    <script>
        document.querySelector('[data-print-report]').addEventListener('click', () => window.print());
    </script>
</body>
</html>
