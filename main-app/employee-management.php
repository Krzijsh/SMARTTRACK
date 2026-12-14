<?php
$editId=(int)($_GET['edit']??0);
$employeeEdit=$editId?(rows('SELECT e.*,u.username,u.profile_picture,u.profile_picture_mime,u.first_name,u.middle_name,u.last_name,u.date_of_birth,u.contact_number,u.email_address,u.physical_address FROM employees e LEFT JOIN users u ON u.id=e.user_id WHERE e.id=?',[$editId])[0]??null):null;
$hasLinkedAccount=!empty($employeeEdit['user_id']);
$employeeRows=rows('SELECT e.*,u.username,u.profile_picture,COALESCE(c.allocated,0) allocated,COALESCE(c.used,0) used FROM employees e LEFT JOIN users u ON u.id=e.user_id LEFT JOIN employee_leave_credits c ON c.employee_id=e.id ORDER BY e.full_name');
$departmentOptions=['Administration','Accounting','Customer Service','Engineering','Finance','Human Resources','IT Department','Logistics','Maintenance','Marketing','Operations','Production','Quality Assurance','Sales','Security','Warehouse'];
foreach(rows("SELECT DISTINCT TRIM(department) value FROM employees WHERE TRIM(department)<>'' ORDER BY value") as $departmentOption){
    if(!in_array($departmentOption['value'],$departmentOptions,true))$departmentOptions[]=$departmentOption['value'];
}
sort($departmentOptions,SORT_NATURAL|SORT_FLAG_CASE);
$positionOptions=['Accountant','Administrative Assistant','Customer Service Representative','Department Manager','Engineer','HR Officer','IT Support Specialist','Maintenance Technician','Marketing Officer','Operations Officer','Production Operator','Quality Assurance Inspector','Sales Associate','Security Guard','Supervisor','Technician','Warehouse Staff'];
foreach(rows("SELECT DISTINCT TRIM(position) value FROM employees WHERE position IS NOT NULL AND TRIM(position)<>'' ORDER BY value") as $option){
    if(!in_array($option['value'],$positionOptions,true))$positionOptions[]=$option['value'];
}
$employmentTypeOptions=['Full Time','Part Time','Contractual','Project-based','Temporary','Casual','Seasonal','Probationary','Internship'];
foreach(rows("SELECT DISTINCT TRIM(employment_type) value FROM employees WHERE employment_type IS NOT NULL AND TRIM(employment_type)<>'' ORDER BY value") as $option){
    if(!in_array($option['value'],$employmentTypeOptions,true))$employmentTypeOptions[]=$option['value'];
}
$scheduleOptions=rows("SELECT id,name FROM work_schedules WHERE active=1 ORDER BY name");
$employeeSchedule=$employeeEdit?scheduleForEmployee($employeeEdit['id'],$employeeEdit['department'],date('Y-m-d')):null;
$nameParts=explode(' ',trim((string)($employeeEdit['full_name']??'')));
$fallbackFirst=$nameParts?array_shift($nameParts):'';
$fallbackLast=$nameParts?array_pop($nameParts):'';
$fallbackMiddle=implode(' ',$nameParts);
?>
<section class="content">
    <h2>Employees</h2>
    <p class="muted">Register employee details, RFID cards, and account access. Assign or change schedules from the Scheduling page.</p>
    <form class="form-grid employee-form" enctype="multipart/form-data" method="post" action="action.php">
        <input type="hidden" name="action" value="employee_save">
        <input type="hidden" name="id" value="<?=h($employeeEdit['id']??0)?>">
        <fieldset class="form-section">
            <legend>Personal information</legend>
            <label>First name <span class="required-mark">*</span><input name="first_name" maxlength="80" required value="<?=h($employeeEdit['first_name']??$fallbackFirst)?>"></label>
            <label>Middle name<input name="middle_name" maxlength="80" value="<?=h($employeeEdit['middle_name']??$fallbackMiddle)?>"></label>
            <label>Last name <span class="required-mark">*</span><input name="last_name" maxlength="80" required value="<?=h($employeeEdit['last_name']??$fallbackLast)?>"></label>
            <label>Date of birth<input type="date" name="date_of_birth" max="<?=date('Y-m-d')?>" value="<?=h($employeeEdit['date_of_birth']??'')?>"></label>
            <label>Contact number<input name="contact_number" maxlength="40" autocomplete="tel" value="<?=h($employeeEdit['contact_number']??'')?>"></label>
            <label>Email address<input type="email" name="email_address" maxlength="254" autocomplete="email" value="<?=h($employeeEdit['email_address']??'')?>"></label>
            <label class="wide-field">Complete address<textarea name="physical_address" maxlength="500" rows="2"><?=h($employeeEdit['physical_address']??'')?></textarea></label>
            <label>Profile picture (JPG, PNG, WebP · max 3 MB)<input type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp"></label>
            <?php if(!empty($employeeEdit['profile_picture'])||!empty($employeeEdit['profile_picture_mime'])):?>
                <label class="check-label"><input type="checkbox" name="remove_profile_picture" value="1"> Remove current picture</label>
            <?php endif;?>
        </fieldset>
        <fieldset class="form-section">
            <legend>Emergency contact</legend>
            <label>Contact name<input name="emergency_contact_name" maxlength="120" autocomplete="name" value="<?=h($employeeEdit['emergency_contact_name']??'')?>"></label>
            <label>Relationship<input name="emergency_contact_relationship" maxlength="80" value="<?=h($employeeEdit['emergency_contact_relationship']??'')?>"></label>
            <label>Contact number<input name="emergency_contact_number" maxlength="40" autocomplete="tel" value="<?=h($employeeEdit['emergency_contact_number']??'')?>"></label>
        </fieldset>
        <fieldset class="form-section">
            <legend>Employment information</legend>
            <label>Employee ID <span class="required-mark">*</span><input name="employee_code" maxlength="30" required value="<?=h($employeeEdit['employee_code']??'')?>" autocomplete="off"></label>
            <label>Department <span class="required-mark">*</span><select name="department" required><option value="" disabled <?=empty($employeeEdit['department'])?'selected':''?>>Select a department</option><?php foreach($departmentOptions as $departmentOption):?><option value="<?=h($departmentOption)?>" <?=($employeeEdit['department']??'')===$departmentOption?'selected':''?>><?=h($departmentOption)?></option><?php endforeach;?><option value="__custom__">Other / Add a department</option></select></label>
            <label class="wide-field department-custom-field" data-department-custom hidden>New department name<input name="department_custom" maxlength="100" autocomplete="organization" placeholder="Enter the department name" disabled></label>
            <label>Position<select name="position"><option value="" disabled <?=empty($employeeEdit['position'])?'selected':''?>>Select a position</option><?php foreach($positionOptions as $option):?><option value="<?=h($option)?>" <?=($employeeEdit['position']??'')===$option?'selected':''?>><?=h($option)?></option><?php endforeach;?><option value="__custom__">Other / Add a position</option></select></label>
            <label class="wide-field position-custom-field" data-position-custom hidden>New position<input name="position_custom" maxlength="100" placeholder="Enter the position" disabled></label>
            <label>Employment type<select name="employment_type"><option value="" disabled <?=empty($employeeEdit['employment_type'])?'selected':''?>>Select an employment type</option><?php foreach($employmentTypeOptions as $option):?><option value="<?=h($option)?>" <?=($employeeEdit['employment_type']??'')===$option?'selected':''?>><?=h($option)?></option><?php endforeach;?><option value="__custom__">Other / Add an employment type</option></select></label>
            <label class="wide-field employment-type-custom-field" data-employment-type-custom hidden>New employment type<input name="employment_type_custom" maxlength="60" placeholder="Enter the employment type" disabled></label>
            <label>Date hired<input type="date" name="date_hired" value="<?=h($employeeEdit['date_hired']??'')?>"></label>
            <label>Employment status<select name="status"><option value="active" <?=($employeeEdit['status']??'active')==='active'?'selected':''?>>Active</option><option value="inactive" <?=($employeeEdit['status']??'')==='inactive'?'selected':''?>>Inactive</option></select></label>
            <?php if($employeeEdit):?>
                <p class="field-help">Assigned schedule: <?=h($employeeSchedule['name'])?>. Manage schedule changes from Scheduling to preserve the assignment history.</p>
            <?php else:?>
                <label>Assigned work schedule<select name="schedule_id"><option value="">Assign later from Scheduling</option><?php foreach($scheduleOptions as $scheduleOption):?><option value="<?=$scheduleOption['id']?>"><?=h($scheduleOption['name'])?></option><?php endforeach;?></select></label>
                <label>Schedule effective from<input type="date" name="schedule_effective_from" value="<?=date('Y-m-d')?>"></label>
            <?php endif;?>
        </fieldset>
        <fieldset class="form-section">
            <legend>RFID information</legend>
            <label>RFID card UID <span class="required-mark">*</span><input name="rfid_uid" maxlength="100" required value="<?=h($employeeEdit['rfid_uid']??'')?>" autocomplete="off"></label>
            <p class="field-help">Assignment status: <?=$employeeEdit?'Assigned to this employee':'Ready to assign when the employee is saved'?>. A UID can only be used by one employee.</p>
        </fieldset>
        <fieldset class="form-section">
            <legend>Account information</legend>
            <label>Username <span class="required-mark">*</span><input name="username" maxlength="50" required value="<?=h($employeeEdit['username']??'')?>" autocomplete="username"></label>
            <label><?=$hasLinkedAccount?'New password (optional)':'Temporary password'?><?=$hasLinkedAccount?'':' <span class="required-mark">*</span>'?><input type="password" name="password" <?=$hasLinkedAccount?'':'required'?> minlength="6" autocomplete="new-password" placeholder="<?=$hasLinkedAccount?'Leave blank to keep the current password':'At least 6 characters'?>"></label>
            <p class="field-help">This account has the Employee role. Account access follows the employment status above.</p>
        </fieldset>
        <div class="form-actions">
            <button><?=$employeeEdit?'Save employee':'Register employee'?></button>
            <?php if($employeeEdit):?><a class="button secondary" href="dashboard.php?page=employees">Cancel</a><?php endif;?>
        </div>
    </form>
    <div class="table-wrap">
        <table class="employee-list-table">
            <tr><th>EMPLOYEE</th><th>EMPLOYEE ID</th><th>DEPARTMENT / POSITION</th><th>RFID UID</th><th>LEAVE BALANCE</th><th>STATUS</th><th>ACTIONS</th></tr>
            <?php foreach($employeeRows as $row):?>
                <tr>
                    <td class="person-cell"><?=avatar($row['user_id'],$row['profile_picture'],$row['full_name'])?><span><?=h($row['full_name'])?></span></td>
                    <td><?=h($row['employee_code'])?></td>
                    <td><?=h($row['department'])?><?=!empty($row['position'])?'<br>'.h($row['position']):''?></td>
                    <td><?=h($row['rfid_uid'])?></td>
                    <td><?=h(number_format(max(0,(float)$row['allocated']-(float)$row['used']),2))?> / <?=h(number_format((float)$row['allocated'],2))?></td>
                    <td><?=h($row['status'])?></td>
                    <td><div class="admin-actions">
                        <a class="action-button" href="dashboard.php?page=employees&amp;edit=<?=$row['id']?>">Edit</a>
                        <form class="inline" method="post" action="action.php"><input type="hidden" name="action" value="employee_status"><input type="hidden" name="id" value="<?=$row['id']?>"><button class="small-button" type="submit"><?=$row['status']==='active'?'Deactivate':'Activate'?></button></form>
                    </div></td>
                </tr>
            <?php endforeach;?>
            <?php if(!$employeeRows):?><tr><td colspan="7" class="empty-state">No employees are registered yet. Use Register employee to add the first account.</td></tr><?php endif;?>
        </table>
    </div>
</section>
