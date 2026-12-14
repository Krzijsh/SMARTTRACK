<?php
require 'auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    exit('Invalid request token. Refresh the page and try again.');
}
$role = $_SESSION['role'];
$action = $_POST['action'] ?? '';

function uploadFile($field, $directory)
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE)
        return null;
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK)
        throw new Exception('The uploaded file could not be received.');
    if ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024)
        throw new Exception('Attachments must be no larger than 5 MB.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    if (!isset($allowed[$mime]))
        throw new Exception('Attachments must be PDF, JPG, or PNG files.');
    if ($mime === 'application/pdf' && file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-')
        throw new Exception('The PDF attachment is invalid.');
    $uploadRoot = __DIR__ . '/uploads';
    $base = $uploadRoot . '/' . $directory;
    if (!is_dir($base) && !mkdir($base, 0755, true))
        throw new Exception('Upload storage is unavailable.');
    if (DIRECTORY_SEPARATOR !== '\\') {
        foreach ([$uploadRoot, $base] as $path) {
            if (!chmod($path, 0755))
                throw new Exception('Upload storage permissions prevent files from being accessed.');
        }
    }
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $target = $base . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $target))
        throw new Exception('The uploaded file could not be saved.');
    if (DIRECTORY_SEPARATOR !== '\\' && !chmod($target, 0644)) {
        unlink($target);
        throw new Exception('The uploaded file permissions prevent it from being accessed.');
    }
    return $directory . '/' . $name;
}
function readProfilePictureUpload($field)
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE)
        return null;
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK)
        throw new Exception('The uploaded file could not be received.');
    if ($file['size'] <= 0 || $file['size'] > 3 * 1024 * 1024)
        throw new Exception('Profile images must be no larger than 3 MB.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    $image = @getimagesize($file['tmp_name']);
    if (!$image || !in_array($mime, $allowed, true) || $image['mime'] !== $mime)
        throw new Exception('Upload a valid JPG, PNG, or WebP image.');
    $contents = file_get_contents($file['tmp_name']);
    if ($contents === false)
        throw new Exception('The uploaded file could not be read.');
    return ['mime' => $mime, 'data' => $contents];
}
function removeStoredFile($relative)
{
    if (!$relative)
        return;
    $name = basename((string) $relative);
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $name))
        return;
    $path = __DIR__ . '/uploads/' . basename(dirname((string) $relative)) . '/' . $name;
    if (is_file($path))
        unlink($path);
}
function setUserPicture($userId)
{
    global $pdo;
    $old = rows('SELECT profile_picture FROM users WHERE id=?', [$userId])[0]['profile_picture'] ?? null;
    if (isset($_POST['remove_profile_picture'])) {
        $pdo->prepare('UPDATE users SET profile_picture=NULL,profile_picture_data=NULL,profile_picture_mime=NULL WHERE id=?')->execute([$userId]);
        removeStoredFile($old);
        return;
    }
    $picture = readProfilePictureUpload('profile_picture');
    if ($picture !== null) {
        $statement = $pdo->prepare('UPDATE users SET profile_picture=NULL,profile_picture_data=?,profile_picture_mime=? WHERE id=?');
        $statement->bindValue(1, $picture['data'], PDO::PARAM_LOB);
        $statement->bindValue(2, $picture['mime'], PDO::PARAM_STR);
        $statement->bindValue(3, (int) $userId, PDO::PARAM_INT);
        $statement->execute();
        removeStoredFile($old);
    }
}
function validDate($value)
{
    $date = DateTime::createFromFormat('!Y-m-d', (string) $value);
    return $date && $date->format('Y-m-d') === $value ? $date : false;
}
function validWorkingDays($days)
{
    $normalized = strtolower(str_replace(' ', '', trim((string) $days)));
    if (in_array($normalized, ['monday-friday', 'mon-fri', 'everyday', 'daily'], true))
        return true;
    $dayNames = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    $parts = explode(',', $normalized);
    return $normalized !== '' && count(array_filter($parts, function ($day) use ($dayNames) {
        return in_array($day, $dayNames, true); })) === count($parts);
}
function requestedWorkdays($employeeId, $department, $start, $end)
{
    global $pdo;
    $days = 0;
    $date = clone $start;
    while ($date <= $end) {
        $key = $date->format('Y-m-d');
        $schedule = scheduleForEmployee($employeeId, $department, $key);
        $s = $pdo->prepare('SELECT id FROM holidays WHERE holiday_date=?');
        $s->execute([$key]);
        if (scheduleWorksOn($schedule, $key) && !$s->fetchColumn())
            $days++;
        $date->modify('+1 day');
    }
    return $days;
}
function recordLeaveAttendance($employeeId, $department, $start, $end, $status)
{
    global $pdo;
    $date = clone $start;
    while ($date <= $end) {
        $key = $date->format('Y-m-d');
        $schedule = attendanceScheduleSnapshot(scheduleForEmployee($employeeId, $department, $key));
        $s = $pdo->prepare('SELECT id,time_in,time_out FROM attendance WHERE employee_id=? AND attendance_date=? ORDER BY id DESC LIMIT 1');
        $s->execute([$employeeId, $key]);
        $existing = $s->fetch();
        $holiday = $pdo->prepare('SELECT id FROM holidays WHERE holiday_date=?');
        $holiday->execute([$key]);
        if (scheduleWorksOn($schedule, $key) && !$holiday->fetchColumn()) {
            if (!$existing)
                $pdo->prepare('INSERT INTO attendance(employee_id,attendance_date,attendance_status,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$employeeId, $key, $status, $schedule['id'], $schedule['name'], $schedule['time_in'], $schedule['time_out'], $schedule['grace_minutes'], $schedule['working_days']]);
            elseif (empty($existing['time_in']) && empty($existing['time_out']))
                $pdo->prepare('UPDATE attendance SET attendance_status=? WHERE id=?')->execute([$status, $existing['id']]);
        }
        $date->modify('+1 day');
    }
}

try {
    if ($action === 'save_settings') {
        adminOnly();
        $pdo->beginTransaction();
        $allowed = ['time_in', 'time_out', 'late_grace_minutes', 'break_minutes', 'lunch_minutes', 'work_days', 'manual_entry_minutes'];
        foreach ($allowed as $key) {
            $value = trim($_POST[$key] ?? '');
            if ($key === 'time_in' || $key === 'time_out') {
                if (isset($_POST[$key . '_hour'], $_POST[$key . '_minute'], $_POST[$key . '_period'])) {
                    $hour = (int) $_POST[$key . '_hour'];
                    $minute = $_POST[$key . '_minute'];
                    $period = $_POST[$key . '_period'];
                    if ($hour < 1 || $hour > 12 || !preg_match('/^[0-5]\d$/', $minute) || !in_array($period, ['AM', 'PM'], true))
                        throw new Exception('Select a valid 12-hour time.');
                    $hour = $hour % 12;
                    if ($period === 'PM')
                        $hour += 12;
                    $value = sprintf('%02d:%02d', $hour, (int) $minute);
                } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value))
                    throw new Exception('Select a valid time.');
            } elseif ($key === 'work_days' && !validWorkingDays($value))
                throw new Exception('Enter valid working days using day names or Monday-Friday.');
            elseif ($key !== 'work_days' && (!ctype_digit($value) || (int) $value > 600))
                throw new Exception('Enter a valid number of minutes.');
            $s = $pdo->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
            $s->execute([$key, $value]);
        }
        auditLog('attendance_settings_changed', 'Updated global attendance rules.', $_SESSION['user_id']);
        $pdo->commit();
        $_SESSION['flash'] = 'Settings saved successfully.';
        header('Location:dashboard.php?page=settings');
        exit;
    }
    if ($action === 'save_profile') {
        $name = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $first = trim($_POST['first_name'] ?? '');
        $middle = trim($_POST['middle_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $birthInput = trim($_POST['date_of_birth'] ?? '');
        $birthDate = $birthInput ? validDate($birthInput) : null;
        $contact = trim($_POST['contact_number'] ?? '');
        $email = trim($_POST['email_address'] ?? '');
        $address = trim($_POST['physical_address'] ?? '');
        if ($first !== '' && $last !== '')
            $name = trim(implode(' ', array_filter([$first, $middle, $last])));
        if (!$name || strlen($name) > 120 || !$username || strlen($username) > 50)
            throw new Exception('Enter a valid name and username.');
        if (($birthInput && !$birthDate) || ($birthDate && $birthDate->format('Y-m-d') > date('Y-m-d')))
            throw new Exception('Enter a valid date of birth.');
        if ($contact !== '' && (!preg_match('/^[0-9+().\-\s]{1,40}$/', $contact)))
            throw new Exception('Enter a valid contact number.');
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254))
            throw new Exception('Enter a valid email address.');
        if (strlen($address) > 500)
            throw new Exception('The address is too long.');
        if ($password !== $confirmPassword)
            throw new Exception('New passwords do not match.');
        if ($password !== '' && strlen($password) < 6)
            throw new Exception('New password must be at least 6 characters.');
        if (countRows('SELECT COUNT(*) FROM users WHERE username=? AND id<>?', [$username, $_SESSION['user_id']]))
            throw new Exception('Username is already in use.');
        $pdo->beginTransaction();
        $emergencyName = trim($_POST['emergency_contact_name'] ?? '');
        $emergencyRelationship = trim($_POST['emergency_contact_relationship'] ?? '');
        $emergencyNumber = trim($_POST['emergency_contact_number'] ?? '');
        if ($role === 'employee') {
            if (strlen($emergencyName) > 120 || strlen($emergencyRelationship) > 80)
                throw new Exception('Emergency contact details exceed the allowed length.');
            if ($emergencyNumber !== '' && !preg_match('/^[0-9+().\-\s]{1,40}$/', $emergencyNumber))
                throw new Exception('Enter a valid emergency contact number.');
        }
        $s = $pdo->prepare('UPDATE users SET full_name=?,first_name=?,middle_name=?,last_name=?,date_of_birth=?,contact_number=?,email_address=?,physical_address=?,username=? WHERE id=?');
        $s->execute([$name, $first ?: null, $middle ?: null, $last ?: null, $birthDate ? $birthDate->format('Y-m-d') : null, $contact ?: null, $email ?: null, $address ?: null, $username, $_SESSION['user_id']]);
        $s = $pdo->prepare('UPDATE employees SET full_name=? WHERE user_id=?');
        $s->execute([$name, $_SESSION['user_id']]);
        if ($role === 'employee') {
            $pdo->prepare('UPDATE employees SET emergency_contact_name=?,emergency_contact_relationship=?,emergency_contact_number=? WHERE user_id=?')
                ->execute([$emergencyName ?: null, $emergencyRelationship ?: null, $emergencyNumber ?: null, $_SESSION['user_id']]);
        }
        if ($password !== '')
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $_SESSION['user_id']]);
        setUserPicture((int) $_SESSION['user_id']);
        $pdo->commit();
        $_SESSION['full_name'] = $name;
        $_SESSION['username'] = $username;
        auditLog('profile_updated', 'User updated account details.', $_SESSION['user_id']);
        $_SESSION['flash'] = $password !== '' ? 'Profile updated. Password changed successfully.' : 'Profile updated.';
        header('Location:dashboard.php?page=account');
        exit;
    }
    if ($action === 'employee_save') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $first = trim($_POST['first_name'] ?? '');
        $middle = trim($_POST['middle_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $name = trim(implode(' ', array_filter([$first, $middle, $last])));
        $code = trim($_POST['employee_code'] ?? '');
        $departmentChoice = trim($_POST['department'] ?? '');
        $department = $departmentChoice === '__custom__' ? trim($_POST['department_custom'] ?? '') : $departmentChoice;
        $positionChoice = trim($_POST['position'] ?? '');
        $position = $positionChoice === '__custom__' ? trim($_POST['position_custom'] ?? '') : $positionChoice;
        $employmentTypeChoice = trim($_POST['employment_type'] ?? '');
        $employmentType = $employmentTypeChoice === '__custom__' ? trim($_POST['employment_type_custom'] ?? '') : $employmentTypeChoice;
        $dateHiredInput = trim($_POST['date_hired'] ?? '');
        $dateHired = $dateHiredInput ? validDate($dateHiredInput) : null;
        $birthInput = trim($_POST['date_of_birth'] ?? '');
        $birthDate = $birthInput ? validDate($birthInput) : null;
        $contact = trim($_POST['contact_number'] ?? '');
        $email = trim($_POST['email_address'] ?? '');
        $address = trim($_POST['physical_address'] ?? '');
        $emergencyName = trim($_POST['emergency_contact_name'] ?? '');
        $emergencyRelationship = trim($_POST['emergency_contact_relationship'] ?? '');
        $emergencyNumber = trim($_POST['emergency_contact_number'] ?? '');
        $rfid = trim($_POST['rfid_uid'] ?? '');
        $status = $_POST['status'] ?? 'active';
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $scheduleDateInput = trim($_POST['schedule_effective_from'] ?? '');
        $scheduleDate = $scheduleDateInput ? validDate($scheduleDateInput) : new DateTime(date('Y-m-d'));
        if (!$first || !$last || !$code || !$department || !$rfid || !in_array($status, ['active', 'inactive'], true))
            throw new Exception('Enter first and last name, employee ID, department, RFID UID, and a valid employment status.');
        if (($positionChoice === '__custom__' && !$position) || ($employmentTypeChoice === '__custom__' && !$employmentType))
            throw new Exception('Enter a value for each custom position or employment type selected.');
        if (strlen($name) > 120 || strlen($code) > 30 || strlen($department) > 100 || strlen($position) > 100 || strlen($employmentType) > 60 || strlen($emergencyName) > 120 || strlen($emergencyRelationship) > 80)
            throw new Exception('One or more employee fields exceed the allowed length.');
        if (($dateHiredInput && !$dateHired) || ($birthInput && !$birthDate) || ($birthDate && $birthDate->format('Y-m-d') > date('Y-m-d')))
            throw new Exception('Enter valid employment and personal dates.');
        if ($contact !== '' && !preg_match('/^[0-9+().\-\s]{1,40}$/', $contact))
            throw new Exception('Enter a valid contact number.');
        if ($emergencyNumber !== '' && !preg_match('/^[0-9+().\-\s]{1,40}$/', $emergencyNumber))
            throw new Exception('Enter a valid emergency contact number.');
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254))
            throw new Exception('Enter a valid email address.');
        if (strlen($address) > 500)
            throw new Exception('The address is too long.');
        if (!$scheduleDate || ($scheduleDateInput && !validDate($scheduleDateInput)))
            throw new Exception('Select a valid schedule effective date.');
        $linkedUser = 0;
        if ($id) {
            $s = $pdo->prepare('SELECT user_id FROM employees WHERE id=?');
            $s->execute([$id]);
            $existingEmployee = $s->fetch();
            if (!$existingEmployee)
                throw new Exception('Employee was not found.');
            $linkedUser = (int) $existingEmployee['user_id'];
        }
        if (!$username || strlen($username) > 50)
            throw new Exception('Enter a valid employee username.');
        if ((!$id || !$linkedUser) && strlen($password) < 6)
            throw new Exception('A new employee account needs a password of at least 6 characters.');
        if ($id && $linkedUser && $password !== '' && strlen($password) < 6)
            throw new Exception('New password must be at least 6 characters.');
        if (countRows('SELECT COUNT(*) FROM employees WHERE employee_code=? AND id<>?', [$code, $id]))
            throw new Exception('Employee ID is already in use.');
        if (countRows('SELECT COUNT(*) FROM employees WHERE rfid_uid=? AND id<>?', [$rfid, $id]))
            throw new Exception('RFID UID is already assigned.');
        if (countRows('SELECT COUNT(*) FROM users WHERE username=? AND id<>?', [$username, $linkedUser]))
            throw new Exception('Username is already in use.');
        $scheduleEffectiveEnd = null;
        if ($scheduleId) {
            $scheduleCheck = $pdo->prepare('SELECT id,effective_end FROM work_schedules WHERE id=? AND active=1 AND (effective_start IS NULL OR effective_start<=?) AND (effective_end IS NULL OR effective_end>=?)');
            $scheduleCheck->execute([$scheduleId, $scheduleDate->format('Y-m-d'), $scheduleDate->format('Y-m-d')]);
            $selectedSchedule = $scheduleCheck->fetch();
            if (!$selectedSchedule)
                throw new Exception('Choose an active schedule valid for the selected effective date.');
            $scheduleEffectiveEnd = $selectedSchedule['effective_end'];
        }
        $pdo->beginTransaction();
        if ($id) {
            $pdo->prepare('UPDATE employees SET employee_code=?,full_name=?,department=?,position=?,employment_type=?,date_hired=?,emergency_contact_name=?,emergency_contact_relationship=?,emergency_contact_number=?,rfid_uid=?,status=? WHERE id=?')->execute([$code, $name, $department, $position ?: null, $employmentType ?: null, $dateHired ? $dateHired->format('Y-m-d') : null, $emergencyName ?: null, $emergencyRelationship ?: null, $emergencyNumber ?: null, $rfid, $status, $id]);
            if ($linkedUser) {
                $pdo->prepare('UPDATE users SET username=?,full_name=?,first_name=?,middle_name=?,last_name=?,date_of_birth=?,contact_number=?,email_address=?,physical_address=?,status=? WHERE id=?')->execute([$username, $name, $first, $middle ?: null, $last, $birthDate ? $birthDate->format('Y-m-d') : null, $contact ?: null, $email ?: null, $address ?: null, $status, $linkedUser]);
                if ($password !== '')
                    $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $linkedUser]);
                setUserPicture($linkedUser);
            } else {
                $pdo->prepare("INSERT INTO users(username,password_hash,role,full_name,first_name,middle_name,last_name,date_of_birth,contact_number,email_address,physical_address,status) VALUES(?,?,'employee',?,?,?,?,?,?,?,?,?)")->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name, $first, $middle ?: null, $last, $birthDate ? $birthDate->format('Y-m-d') : null, $contact ?: null, $email ?: null, $address ?: null, $status]);
                $linkedUser = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE employees SET user_id=? WHERE id=?')->execute([$linkedUser, $id]);
                setUserPicture($linkedUser);
            }
            $_SESSION['flash'] = 'Employee updated.';
        } else {
            $pdo->prepare("INSERT INTO users(username,password_hash,role,full_name,first_name,middle_name,last_name,date_of_birth,contact_number,email_address,physical_address,status) VALUES(?,?,'employee',?,?,?,?,?,?,?,?,?)")->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name, $first, $middle ?: null, $last, $birthDate ? $birthDate->format('Y-m-d') : null, $contact ?: null, $email ?: null, $address ?: null, $status]);
            $userId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO employees(user_id,employee_code,full_name,department,position,employment_type,date_hired,emergency_contact_name,emergency_contact_relationship,emergency_contact_number,rfid_uid,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$userId, $code, $name, $department, $position ?: null, $employmentType ?: null, $dateHired ? $dateHired->format('Y-m-d') : null, $emergencyName ?: null, $emergencyRelationship ?: null, $emergencyNumber ?: null, $rfid, $status]);
            $employeeId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO employee_leave_credits(employee_id) VALUES(?)')->execute([$employeeId]);
            setUserPicture($userId);
            if ($scheduleId)
                $pdo->prepare('INSERT INTO schedule_assignments(schedule_id,employee_id,effective_from,effective_to,created_by) VALUES(?,?,?,?,?)')->execute([$scheduleId, $employeeId, $scheduleDate->format('Y-m-d'), $scheduleEffectiveEnd, $_SESSION['user_id']]);
            $_SESSION['flash'] = 'Employee added.';
        }
        $pdo->commit();
        auditLog($id ? 'employee_updated' : 'employee_created', $code . ' · ' . $name, $_SESSION['user_id']);
        header('Location:dashboard.php?page=employees');
        exit;
    }
    if ($action === 'employee_status') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE employees SET status=IF(status='active','inactive','active') WHERE id=?")->execute([$id]);
        $pdo->prepare("UPDATE users u JOIN employees e ON e.user_id=u.id SET u.status=e.status WHERE e.id=?")->execute([$id]);
        auditLog('employee_status_changed', 'Employee ID ' . $id, $_SESSION['user_id']);
        $_SESSION['flash'] = 'Employee status changed.';
        header('Location:dashboard.php?page=employees');
        exit;
    }
    if ($action === 'admin_save') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $status = $_POST['status'] ?? 'active';
        if (!$name || !$username || !in_array($status, ['active', 'inactive'], true))
            throw new Exception('Complete required fields.');
        $pdo->beginTransaction();
        if ($id) {
            if ($id === (int) $_SESSION['user_id'] && $status !== 'active')
                throw new Exception('You cannot deactivate your own account.');
            $pdo->prepare("UPDATE users SET full_name=?,username=?,status=? WHERE id=? AND role='admin'")->execute([$name, $username, $status, $id]);
            if ($password !== '') {
                if (strlen($password) < 6)
                    throw new Exception('Password must be at least 6 characters.');
                $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='admin'")->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
            setUserPicture($id);
            $_SESSION['flash'] = 'Administrator updated.';
        } else {
            if (strlen($password) < 6)
                throw new Exception('New administrator password must be at least 6 characters.');
            $pdo->prepare("INSERT INTO users(username,password_hash,role,full_name,status) VALUES(?,?, 'admin',?,?)")->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name, $status]);
            $id = (int) $pdo->lastInsertId();
            setUserPicture($id);
            $_SESSION['flash'] = 'Administrator added.';
        }
        $pdo->commit();
        auditLog('admin_account_changed', $username, $_SESSION['user_id']);
        header('Location:dashboard.php?page=admins');
        exit;
    }
    if ($action === 'admin_status') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === (int) $_SESSION['user_id'])
            throw new Exception('You cannot deactivate your own account.');
        $pdo->prepare("UPDATE users SET status=IF(status='active','inactive','active') WHERE id=? AND role='admin'")->execute([$id]);
        auditLog('admin_status_changed', 'Admin ID ' . $id, $_SESSION['user_id']);
        $_SESSION['flash'] = 'Administrator status changed.';
        header('Location:dashboard.php?page=admins');
        exit;
    }
    if ($action === 'leave_submit') {
        if ($role !== 'employee')
            throw new Exception('Only employees can submit leave applications.');
        $s = $pdo->prepare("SELECT id,department FROM employees WHERE user_id=? AND status='active'");
        $s->execute([$_SESSION['user_id']]);
        $employee = $s->fetch();
        if (!$employee)
            throw new Exception('Employee profile is unavailable.');
        $start = validDate($_POST['leave_date'] ?? '');
        $end = validDate($_POST['leave_end_date'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        $typeId = (int) ($_POST['leave_type_id'] ?? 0);
        $halfDay = isset($_POST['half_day']);
        if (!$start || !$end || $end < $start || !$reason || strlen($reason) > 250)
            throw new Exception('Enter a valid leave date range and reason.');
        if ($halfDay && $start->format('Y-m-d') !== $end->format('Y-m-d'))
            throw new Exception('Half-day leave must use the same start and end date.');
        $s = $pdo->prepare('SELECT * FROM leave_types WHERE id=? AND active=1');
        $s->execute([$typeId]);
        $type = $s->fetch();
        if (!$type)
            throw new Exception('Select an active leave type.');
        $attachment = uploadFile('support_document', 'leave_docs');
        if ($type['requires_document'] && !$attachment)
            throw new Exception('This leave type requires a supporting document.');
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id FROM employees WHERE id=? FOR UPDATE');
        $lock->execute([$employee['id']]);
        $s = $pdo->prepare("SELECT id FROM leave_requests WHERE employee_id=? AND status IN ('Pending','Approved') AND leave_date<=? AND COALESCE(leave_end_date,leave_date)>=? LIMIT 1 FOR UPDATE");
        $s->execute([$employee['id'], $end->format('Y-m-d'), $start->format('Y-m-d')]);
        if ($s->fetchColumn())
            throw new Exception('This date range overlaps an existing leave application.');
        $days = requestedWorkdays($employee['id'], $employee['department'], $start, $end);
        if ($days < 1)
            throw new Exception('The selected range contains no scheduled working days.');
        if ($halfDay)
            $days = 0.5;
        $pdo->prepare("INSERT INTO leave_requests(employee_id,leave_date,leave_end_date,leave_type_id,requested_days,reason,support_document,status) VALUES(?,?,?,?,?,?,?,'Pending')")->execute([$employee['id'], $start->format('Y-m-d'), $end->format('Y-m-d'), $typeId, $days, $reason, $attachment]);
        $pdo->commit();
        auditLog('leave_submitted', $employee['id'] . ' · ' . $start->format('Y-m-d') . ' to ' . $end->format('Y-m-d'), $_SESSION['user_id']);
        $_SESSION['flash'] = 'Leave application submitted.';
        header('Location:dashboard.php?page=leave');
        exit;
    }
    if ($action === 'leave_status') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $rejection = trim($_POST['rejection_reason'] ?? '');
        if (!in_array($status, ['Approved', 'Rejected'], true))
            throw new Exception('Invalid leave decision.');
        if ($status === 'Rejected' && !$rejection)
            throw new Exception('A reason is required when rejecting leave.');
        $pdo->beginTransaction();
        $s = $pdo->prepare("SELECT l.*,e.department,t.deduct_credits,t.insufficient_status FROM leave_requests l JOIN employees e ON e.id=l.employee_id LEFT JOIN leave_types t ON t.id=l.leave_type_id WHERE l.id=? FOR UPDATE");
        $s->execute([$id]);
        $leave = $s->fetch();
        if (!$leave || $leave['status'] !== 'Pending')
            throw new Exception('This leave request is no longer pending.');
        if ($status === 'Approved') {
            $pdo->prepare('INSERT IGNORE INTO employee_leave_credits(employee_id) VALUES(?)')->execute([$leave['employee_id']]);
            $s = $pdo->prepare('SELECT allocated,used FROM employee_leave_credits WHERE employee_id=? FOR UPDATE');
            $s->execute([$leave['employee_id']]);
            $balance = $s->fetch();
            $remaining = max(0, (float) $balance['allocated'] - (float) $balance['used']);
            $deduct = (int) $leave['deduct_credits'] === 1 && (float) $leave['requested_days'] <= $remaining;
            $attendanceStatus = $deduct ? ((float) $leave['requested_days'] < 1 ? 'HALF DAY' : 'ON LEAVE') : ($leave['insufficient_status'] ?: 'ABSENT');
            if ($deduct) {
                $pdo->prepare('UPDATE employee_leave_credits SET used=used+? WHERE employee_id=?')->execute([$leave['requested_days'], $leave['employee_id']]);
                $pdo->prepare('INSERT INTO leave_credit_transactions(employee_id,leave_request_id,created_by,amount,note) VALUES(?,?,?,?,?)')->execute([$leave['employee_id'], $id, $_SESSION['user_id'], -$leave['requested_days'], 'Approved leave deduction']);
            }
            $start = new DateTime($leave['leave_date']);
            $end = new DateTime($leave['leave_end_date'] ?: $leave['leave_date']);
            recordLeaveAttendance($leave['employee_id'], $leave['department'], $start, $end, $attendanceStatus);
        }
        $pdo->prepare('UPDATE leave_requests SET status=?,rejection_reason=?,approved_by=?,updated_at=NOW() WHERE id=?')->execute([$status, $status === 'Rejected' ? $rejection : null, $_SESSION['user_id'], $id]);
        $pdo->commit();
        auditLog('leave_' . $status, strval($id) . ($status === 'Rejected' ? ' · ' . $rejection : ''), $_SESSION['user_id']);
        $_SESSION['flash'] = 'Leave request updated.';
        header('Location:dashboard.php?page=leave');
        exit;
    }
    if ($action === 'leave_cancel') {
        $s = $pdo->prepare("SELECT l.id FROM leave_requests l JOIN employees e ON e.id=l.employee_id WHERE l.id=? AND e.user_id=? AND l.status='Pending'");
        $s->execute([(int) ($_POST['id'] ?? 0), $_SESSION['user_id']]);
        if (!$s->fetchColumn())
            throw new Exception('Only your pending leave requests can be cancelled.');
        $pdo->prepare("UPDATE leave_requests SET status='Cancelled',updated_at=NOW() WHERE id=?")->execute([(int) $_POST['id']]);
        $_SESSION['flash'] = 'Leave request cancelled.';
        header('Location:dashboard.php?page=leave');
        exit;
    }
    if ($action === 'reconcile_attendance') {
        adminOnly();
        $date = validDate($_POST['attendance_date'] ?? '');
        if (!$date || $date->format('Y-m-d') >= date('Y-m-d'))
            throw new Exception('Attendance reconciliation is available for completed dates only.');
        $key = $date->format('Y-m-d');
        $created = reconcileAttendanceDate($key, (int) $_SESSION['user_id']);
        $_SESSION['flash'] = 'Attendance reconciliation completed. ' . $created . ' records created.';
        header('Location:dashboard.php?page=records');
        exit;
    }
    if ($action === 'leave_credit_update') {
        adminOnly();
        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $allocated = filter_var($_POST['allocated'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($allocated === false || $allocated < 0 || $allocated > 99999.99)
            throw new Exception('Enter a valid non-negative leave allocation.');
        $pdo->beginTransaction();
        $pdo->prepare('INSERT IGNORE INTO employee_leave_credits(employee_id) VALUES(?)')->execute([$employeeId]);
        $s = $pdo->prepare('SELECT allocated,used FROM employee_leave_credits WHERE employee_id=? FOR UPDATE');
        $s->execute([$employeeId]);
        $current = $s->fetch();
        if (!$current || (float) $allocated < (float) $current['used'])
            throw new Exception('Allocation cannot be lower than credits already used.');
        $delta = (float) $allocated - (float) $current['allocated'];
        $pdo->prepare('UPDATE employee_leave_credits SET allocated=? WHERE employee_id=?')->execute([$allocated, $employeeId]);
        if ($delta != 0)
            $pdo->prepare('INSERT INTO leave_credit_transactions(employee_id,created_by,amount,note) VALUES(?,?,?,?)')->execute([$employeeId, $_SESSION['user_id'], $delta, 'Allocation adjusted']);
        $pdo->commit();
        auditLog('leave_credits_changed', 'Employee ' . $employeeId . ' allocated ' . $allocated . ' days.', $_SESSION['user_id']);
        $_SESSION['flash'] = 'Leave credits updated.';
        header('Location:dashboard.php?page=leave_credits');
        exit;
    }
    if ($action === 'leave_type_save') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $deduct = isset($_POST['deduct_credits']) ? 1 : 0;
        $requires = isset($_POST['requires_document']) ? 1 : 0;
        $policy = $_POST['insufficient_status'] ?? 'ABSENT';
        $active = isset($_POST['active']) ? 1 : 0;
        if (!$name || strlen($name) > 80 || !in_array($policy, ['ABSENT', 'ON LEAVE'], true))
            throw new Exception('Enter a valid leave type.');
        if ($id)
            $pdo->prepare('UPDATE leave_types SET name=?,deduct_credits=?,requires_document=?,insufficient_status=?,active=? WHERE id=?')->execute([$name, $deduct, $requires, $policy, $active, $id]);
        else
            $pdo->prepare('INSERT INTO leave_types(name,deduct_credits,requires_document,insufficient_status,active) VALUES(?,?,?,?,?)')->execute([$name, $deduct, $requires, $policy, $active]);
        auditLog('leave_type_changed', $name, $_SESSION['user_id']);
        $_SESSION['flash'] = 'Leave type saved.';
        header('Location:dashboard.php?page=leave_types');
        exit;
    }
    if ($action === 'schedule_save') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['shift_type'] ?? 'Custom';
        $timeIn = $_POST['time_in'] ?? '';
        $timeOut = $_POST['time_out'] ?? '';
        $breakStart = $_POST['break_start'] ?? '';
        $breakEnd = $_POST['break_end'] ?? '';
        $grace = (int) ($_POST['grace_minutes'] ?? -1);
        $days = trim($_POST['working_days'] ?? '');
        $start = trim($_POST['effective_start'] ?? '') ?: null;
        $end = trim($_POST['effective_end'] ?? '') ?: null;
        $active = isset($_POST['active']) ? 1 : 0;
        $timePattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';
        if (!$name || !in_array($type, ['Morning', 'Afternoon', 'Night', 'Regular', 'Custom'], true) || !preg_match($timePattern, $timeIn) || !preg_match($timePattern, $timeOut) || $grace < 0 || $grace > 600 || !validWorkingDays($days))
            throw new Exception('Complete the schedule fields with valid times, working days, and grace period.');
        if (($breakStart === '') !== ($breakEnd === '') || ($breakStart !== '' && (!preg_match($timePattern, $breakStart) || !preg_match($timePattern, $breakEnd) || $breakStart === $breakEnd)))
            throw new Exception('Enter both valid break times or leave both blank.');
        if (($start && !validDate($start)) || ($end && !validDate($end)) || ($start && $end && $end < $start))
            throw new Exception('Enter a valid schedule effective date range.');
        $pdo->beginTransaction();
        $values = [$name, $type, $timeIn, $timeOut, $breakStart ?: null, $breakEnd ?: null, $grace, $days, $start, $end, $active];
        $before = null;
        if ($id) {
            $old = rows('SELECT name,shift_type,time_in,time_out,break_start,break_end,grace_minutes,working_days,effective_start,effective_end,active FROM work_schedules WHERE id=?', [$id])[0] ?? null;
            if (!$old)
                throw new Exception('Schedule was not found.');
            $before = $old;
            $values[] = $id;
            $pdo->prepare('UPDATE work_schedules SET name=?,shift_type=?,time_in=?,time_out=?,break_start=?,break_end=?,grace_minutes=?,working_days=?,effective_start=?,effective_end=?,active=? WHERE id=?')->execute($values);
        } else {
            $pdo->prepare('INSERT INTO work_schedules(name,shift_type,time_in,time_out,break_start,break_end,grace_minutes,working_days,effective_start,effective_end,active) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute($values);
            $id = (int) $pdo->lastInsertId();
        }
        $after = ['name' => $name, 'shift_type' => $type, 'time_in' => $timeIn, 'time_out' => $timeOut, 'break_start' => $breakStart ?: null, 'break_end' => $breakEnd ?: null, 'grace_minutes' => $grace, 'working_days' => $days, 'effective_start' => $start, 'effective_end' => $end, 'active' => $active];
        $pdo->prepare('INSERT INTO schedule_change_history(schedule_id,schedule_name,changed_by,old_values,new_values) VALUES(?,?,?,?,?)')->execute([$id, $name, $_SESSION['user_id'], $before ? json_encode($before) : null, json_encode($after)]);
        auditLog('schedule_changed', $name, $_SESSION['user_id']);
        $pdo->commit();
        $_SESSION['flash'] = 'Work schedule saved.';
        header('Location:dashboard.php?page=schedules');
        exit;
    }
    if ($action === 'schedule_delete') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $count = countRows('SELECT COUNT(*) FROM schedule_assignments WHERE schedule_id=?', [$id]);
        if ($count)
            throw new Exception('A schedule with assignment history cannot be deleted; deactivate it instead.');
        $pdo->prepare('DELETE FROM work_schedules WHERE id=?')->execute([$id]);
        auditLog('schedule_deleted', 'Schedule ' . $id, $_SESSION['user_id']);
        $_SESSION['flash'] = 'Schedule deleted.';
        header('Location:dashboard.php?page=schedules');
        exit;
    }
    if ($action === 'schedule_assign') {
        adminOnly();
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $department = trim($_POST['department'] ?? '');
        $from = validDate($_POST['effective_from'] ?? '');
        $toInput = trim($_POST['effective_to'] ?? '');
        $to = $toInput ? validDate($toInput) : null;
        if (!$from || ($toInput && !$to) || (!$employeeId && !$department) || ($employeeId && $department) || ($to && $to < $from))
            throw new Exception('Select one employee or department and a valid effective date range.');
        $s = $pdo->prepare("SELECT id,effective_start,effective_end FROM work_schedules WHERE id=? AND active=1");
        $s->execute([$scheduleId]);
        $selectedSchedule = $s->fetch();
        if (!$selectedSchedule)
            throw new Exception('Select an active schedule.');
        if ($selectedSchedule['effective_start'] && $from->format('Y-m-d') < $selectedSchedule['effective_start'])
            throw new Exception('Schedule assignment must start on or after the schedule effective date.');
        if ($selectedSchedule['effective_end'] && (!$to || $to->format('Y-m-d') > $selectedSchedule['effective_end']))
            throw new Exception('Schedule assignment must end within the schedule effective dates.');
        $targetSql = $employeeId ? 'employee_id=?' : 'employee_id IS NULL AND department=?';
        $target = $employeeId ?: $department;
        $s = $pdo->prepare("SELECT id FROM schedule_assignments WHERE $targetSql AND effective_from<=COALESCE(?, '9999-12-31') AND COALESCE(effective_to,'9999-12-31')>=? LIMIT 1");
        $s->execute([$target, $to ? $to->format('Y-m-d') : null, $from->format('Y-m-d')]);
        if ($s->fetchColumn())
            throw new Exception('This employee or department already has an overlapping schedule assignment.');
        $pdo->prepare('INSERT INTO schedule_assignments(schedule_id,employee_id,department,effective_from,effective_to,created_by) VALUES(?,?,?,?,?,?)')->execute([$scheduleId, $employeeId ?: null, $employeeId ? null : $department, $from->format('Y-m-d'), $to ? $to->format('Y-m-d') : null, $_SESSION['user_id']]);
        auditLog('schedule_assigned', ($employeeId ? 'Employee ' . $employeeId : 'Department ' . $department) . ' · ' . $from->format('Y-m-d'), $_SESSION['user_id']);
        $_SESSION['flash'] = 'Schedule assigned.';
        header('Location:dashboard.php?page=schedules');
        exit;
    }
    if ($action === 'schedule_end_assignment') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $date = validDate($_POST['effective_to'] ?? '');
        if (!$date)
            throw new Exception('Select a valid assignment end date.');
        $s = $pdo->prepare('SELECT effective_from FROM schedule_assignments WHERE id=?');
        $s->execute([$id]);
        $from = $s->fetchColumn();
        if (!$from || $date->format('Y-m-d') < $from)
            throw new Exception('Assignment end date cannot be before its start date.');
        $pdo->prepare('UPDATE schedule_assignments SET effective_to=? WHERE id=?')->execute([$date->format('Y-m-d'), $id]);
        auditLog('schedule_assignment_ended', 'Assignment ' . $id . ' through ' . $date->format('Y-m-d'), $_SESSION['user_id']);
        $_SESSION['flash'] = 'Schedule assignment updated.';
        header('Location:dashboard.php?page=schedules');
        exit;
    }
    if ($action === 'holiday_save') {
        adminOnly();
        $date = validDate($_POST['holiday_date'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $originalDateInput = trim($_POST['original_date'] ?? '');
        if (!$date || !$name || strlen($name) > 120)
            throw new Exception('Enter a valid holiday date and name.');
        if ($originalDateInput !== '') {
            $originalDate = validDate($originalDateInput);
            if (!$originalDate)
                throw new Exception('Enter a valid holiday date and name.');
            $oldDate = $originalDate->format('Y-m-d');
            $newDate = $date->format('Y-m-d');
            $existing = rows('SELECT id FROM holidays WHERE holiday_date=?', [$oldDate])[0] ?? null;
            if (!$existing)
                throw new Exception('Holiday was not found.');
            if ($newDate !== $oldDate && countRows('SELECT COUNT(*) FROM holidays WHERE holiday_date=?', [$newDate]))
                throw new Exception('Another holiday already uses this date.');
            $pdo->prepare('UPDATE holidays SET holiday_date=?,name=?,created_by=? WHERE id=?')->execute([$newDate, $name, $_SESSION['user_id'], $existing['id']]);
            auditLog('holiday_changed', $oldDate . ' changed to ' . $newDate . ' · ' . $name, $_SESSION['user_id']);
        } else {
            $pdo->prepare('INSERT INTO holidays(holiday_date,name,created_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),created_by=VALUES(created_by)')->execute([$date->format('Y-m-d'), $name, $_SESSION['user_id']]);
            auditLog('holiday_changed', $date->format('Y-m-d') . ' · ' . $name, $_SESSION['user_id']);
        }
        $_SESSION['flash'] = 'Holiday saved.';
        header('Location:dashboard.php?page=schedules');
        exit;
    }
    if ($action === 'manual_mode') {
        adminOnly();
        $mode = $_POST['mode'] ?? '';
        if ($mode === 'enable') {
            $password = $_POST['password'] ?? '';
            $s = $pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' AND status='active'");
            $s->execute([$_SESSION['user_id']]);
            $hash = $s->fetchColumn();
            if (!$hash || !password_verify($password, $hash))
                throw new Exception('Administrator password is incorrect.');
            $minutes = max(1, min(60, (int) setting('manual_entry_minutes', '10')));
            $_SESSION['manual_rfid_until'] = time() + $minutes * 60;
            $_SESSION['manual_rfid_last_activity'] = time();
            auditLog('manual_entry_enabled', 'Manual mode enabled for ' . $minutes . ' minutes.', $_SESSION['user_id']);
            $_SESSION['flash'] = 'Manual RFID entry is active for ' . $minutes . ' minutes.';
        } elseif ($mode === 'disable') {
            unset($_SESSION['manual_rfid_until'], $_SESSION['manual_rfid_last_activity']);
            auditLog('manual_entry_disabled', 'Manual mode disabled.', $_SESSION['user_id']);
            $_SESSION['flash'] = 'Manual RFID entry disabled.';
        } else
            throw new Exception('Invalid manual entry mode.');
        header('Location:dashboard.php?page=manual_rfid');
        exit;
    }
    if ($action === 'manual_attendance') {
        adminOnly();
        $until = (int) ($_SESSION['manual_rfid_until'] ?? 0);
        $last = (int) ($_SESSION['manual_rfid_last_activity'] ?? 0);
        if ($until < time() || $last + 600 < time()) {
            unset($_SESSION['manual_rfid_until'], $_SESSION['manual_rfid_last_activity']);
            throw new Exception('Manual entry mode expired. Activate it again to continue.');
        }
        $uid = trim($_POST['rfid_uid'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        if (!$uid || strlen($uid) > 100 || preg_match('/[\x00-\x1F\x7F]/', $uid))
            throw new Exception('Enter a valid RFID UID.');
        if (!$reason || strlen($reason) > 250)
            throw new Exception('A reason is required for every manual attendance entry.');
        $result = processAttendance($uid, 'manual', (int) $_SESSION['user_id'], $reason);
        $_SESSION['manual_rfid_last_activity'] = time();
        $_SESSION['manual_rfid_until'] = time() + max(1, min(60, (int) setting('manual_entry_minutes', '10'))) * 60;
        $_SESSION['flash'] = $result['message'] . ' for ' . $result['employee']['full_name'] . '.';
        header('Location:dashboard.php?page=manual_rfid');
        exit;
    }
    if ($action === 'break_lunch_event') {
        $kind = $_POST['kind'] ?? '';
        $allowed = ['BREAK START', 'BREAK END', 'LUNCH START', 'LUNCH END'];
        if (!in_array($kind, $allowed, true))
            throw new Exception('Invalid break or lunch event.');
        if ($role === 'admin') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $employee = rows('SELECT id FROM employees WHERE id=? AND status=\'active\'', [$employeeId])[0] ?? null;
            if (!$employee)
                throw new Exception('Select an active employee.');
        } else {
            $employee = rows('SELECT id FROM employees WHERE user_id=? AND status=\'active\'', [$_SESSION['user_id']])[0] ?? null;
            if (!$employee)
                throw new Exception('Employee profile is unavailable.');
            $employeeId = (int) $employee['id'];
        }
        $pdo->beginTransaction();
        $attendance = $pdo->prepare('SELECT id,attendance_date,time_in,time_out,schedule_id,schedule_name_snapshot,scheduled_time_in,scheduled_time_out,scheduled_grace_minutes,scheduled_working_days FROM attendance WHERE employee_id=? AND attendance_date IN (CURDATE(),DATE_SUB(CURDATE(),INTERVAL 1 DAY)) AND time_in IS NOT NULL AND time_out IS NULL ORDER BY attendance_date DESC,id DESC LIMIT 1 FOR UPDATE');
        $attendance->execute([$employeeId]);
        $openAttendance = $attendance->fetch();
        if (!$openAttendance)
            throw new Exception('Record Time In before recording a break or lunch.');
        $attendanceId = (int) $openAttendance['id'];
        if ($openAttendance['attendance_date'] < date('Y-m-d')) {
            $employeeDetails = rows('SELECT department FROM employees WHERE id=?', [$employeeId])[0] ?? null;
            $schedule = attendanceScheduleForRecord($openAttendance, $employeeId, $employeeDetails['department'] ?? '', $openAttendance['attendance_date']);
            if (strtotime($schedule['time_out']) > strtotime($schedule['time_in']))
                throw new Exception('An open attendance record from an earlier day needs administrator review.');
        }
        $last = $pdo->prepare('SELECT event_type FROM attendance_events WHERE attendance_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $last->execute([$attendanceId]);
        $lastEvent = $last->fetchColumn();
        $transitionError = attendanceEventTransitionError($lastEvent ?: null, $kind);
        if ($transitionError)
            throw new Exception($transitionError);
        $pdo->prepare('INSERT INTO attendance_events(employee_id,attendance_id,event_type,source,admin_id,reason,created_at) VALUES(?,?,?,?,?,?,NOW())')->execute([$employeeId, $attendanceId, $kind, $role === 'admin' ? 'admin' : 'physical', $role === 'admin' ? (int) $_SESSION['user_id'] : null, null]);
        auditLog('break_lunch_recorded', $kind . ' · Employee ' . $employeeId, $_SESSION['user_id']);
        $pdo->commit();
        $_SESSION['flash'] = ucwords(strtolower($kind)) . ' recorded.';
        header('Location:dashboard.php?page=records');
        exit;
    }
    if ($action === 'attendance_correction_request') {
        $attendanceId = (int) ($_POST['attendance_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        if (!$reason || strlen($reason) > 250)
            throw new Exception('A reason is required for every attendance correction.');
        $timeInInput = trim($_POST['requested_time_in'] ?? '');
        $timeOutInput = trim($_POST['requested_time_out'] ?? '');
        $status = $_POST['requested_status'] ?? '';
        $allowedStatuses = ['PRESENT', 'LATE', 'ABSENT', 'ON LEAVE', 'HALF DAY', 'REST DAY', 'HOLIDAY', 'UNDERTIME'];
        if (!in_array($status, $allowedStatuses, true))
            throw new Exception('Select a valid corrected attendance status.');
        $s = $pdo->prepare('SELECT a.*,e.user_id FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE a.id=?');
        $s->execute([$attendanceId]);
        $attendance = $s->fetch();
        if (!$attendance)
            throw new Exception('Attendance record was not found.');
        if ($role !== 'admin' && (int) $attendance['user_id'] !== (int) $_SESSION['user_id'])
            throw new Exception('You can only request corrections for your own attendance.');
        $parseDateTime = function ($value, $date) {
            if ($value === '')
                return null;
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $date . 'T' . $value);
            return $dt && $dt->format('Y-m-d\TH:i') === $date . 'T' . $value ? $dt : null;
        };
        $requestedIn = $parseDateTime($timeInInput, $attendance['attendance_date']);
        $requestedOut = $parseDateTime($timeOutInput, $attendance['attendance_date']);
        if (($timeInInput && (!$requestedIn)) || ($timeOutInput && (!$requestedOut)))
            throw new Exception('Enter valid corrected time values.');
        if ($requestedIn && $requestedOut && $requestedOut < $requestedIn)
            throw new Exception('Corrected time-out cannot be before time-in.');
        $pdo->beginTransaction();
        $open = $pdo->prepare("SELECT id FROM attendance_corrections WHERE attendance_id=? AND status='Pending' FOR UPDATE");
        $open->execute([$attendanceId]);
        if ($open->fetchColumn())
            throw new Exception('A pending correction already exists for this attendance record.');
        $pdo->prepare('INSERT INTO attendance_corrections(attendance_id,employee_id,requested_by,original_time_in,original_time_out,original_status,requested_time_in,requested_time_out,requested_status,reason,status) VALUES(?,?,?,?,?,?,?,?,?,?,\'Pending\')')->execute([$attendanceId, (int) $attendance['employee_id'], $_SESSION['user_id'], $attendance['time_in'], $attendance['time_out'], $attendance['attendance_status'], $requestedIn ? $requestedIn->format('Y-m-d H:i:s') : null, $requestedOut ? $requestedOut->format('Y-m-d H:i:s') : null, $status, $reason]);
        $pdo->commit();
        auditLog('attendance_correction_requested', 'Attendance ' . $attendanceId, $_SESSION['user_id']);
        $_SESSION['flash'] = 'Attendance correction request submitted.';
        header('Location:dashboard.php?page=records');
        exit;
    }
    if ($action === 'attendance_correction_status') {
        adminOnly();
        $id = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $rejection = trim($_POST['rejection_reason'] ?? '');
        if (!in_array($status, ['Approved', 'Rejected'], true))
            throw new Exception('Invalid correction decision.');
        if ($status === 'Rejected' && !$rejection)
            throw new Exception('A rejection reason is required.');
        $pdo->beginTransaction();
        $s = $pdo->prepare("SELECT * FROM attendance_corrections WHERE id=? FOR UPDATE");
        $s->execute([$id]);
        $correction = $s->fetch();
        if (!$correction || $correction['status'] !== 'Pending')
            throw new Exception('This correction is no longer pending.');
        if ($status === 'Approved') {
            $lateStatus = $correction['requested_status'] === 'LATE' ? 'Late' : 'On Time';
            $pdo->prepare('UPDATE attendance SET time_in=?,time_out=?,attendance_status=?,late_status=? WHERE id=?')->execute([$correction['requested_time_in'], $correction['requested_time_out'], $correction['requested_status'], $lateStatus, $correction['attendance_id']]);
        }
        $pdo->prepare('UPDATE attendance_corrections SET status=?,rejection_reason=?,reviewed_by=?,updated_at=NOW() WHERE id=?')->execute([$status, $status === 'Rejected' ? $rejection : null, $_SESSION['user_id'], $id]);
        $pdo->commit();
        auditLog('attendance_correction_' . $status, strval($id), $_SESSION['user_id']);
        $_SESSION['flash'] = 'Attendance correction ' . $status . '.';
        header('Location:dashboard.php?page=records');
        exit;
    }
    throw new Exception('Unknown action.');
} catch (Throwable $e) {
    if ($pdo->inTransaction())
        $pdo->rollBack();
    $known = ['Name and username are required.', 'New password must be at least 6 characters.', 'Complete all employee fields.', 'Username is required.', 'You cannot deactivate your own account.', 'Complete required fields.', 'Password must be at least 6 characters.', 'Only employees can submit leave applications.', 'Employee profile is unavailable.', 'Enter a valid leave date range and reason.', 'Select an active leave type.', 'This leave type requires a supporting document.', 'This date range overlaps an existing leave application.', 'The selected range contains no scheduled working days.', 'Invalid leave decision.', 'A reason is required when rejecting leave.', 'This leave request is no longer pending.', 'Only your pending leave requests can be cancelled.', 'Enter a valid non-negative leave allocation.', 'Allocation cannot be lower than credits already used.', 'Enter a valid schedule effective date range.', 'Complete the schedule fields with valid times, working days, and grace period.', 'Enter both valid break times or leave both blank.', 'Select one employee or department and a valid effective date range.', 'Select an active schedule.', 'This employee or department already has an overlapping schedule assignment.', 'Select a valid assignment end date.', 'Assignment end date cannot be before its start date.', 'Enter a valid holiday date and name.', 'Holiday was not found.', 'Another holiday already uses this date.', 'A schedule with assignment history cannot be deleted; deactivate it instead.', 'Schedule was not found.', 'Attendance reconciliation is available for completed dates only.', 'Administrator password is incorrect.', 'Invalid manual entry mode.', 'Manual entry mode expired. Activate it again to continue.', 'Enter a valid RFID UID.', 'A reason is required for every manual attendance entry.', 'CARD NOT REGISTERED', 'DUPLICATE SCAN IGNORED', 'An open attendance record from an earlier day needs administrator review.'];
    $known = array_merge($known, ['Enter a valid name and username.', 'New passwords do not match.', 'Enter a valid date of birth.', 'Enter a valid contact number.', 'Enter a valid emergency contact number.', 'Emergency contact details exceed the allowed length.', 'Enter a valid email address.', 'The address is too long.', 'Enter first and last name, employee ID, department, RFID UID, and a valid employment status.', 'One or more employee fields exceed the allowed length.', 'Enter valid employment and personal dates.', 'Enter a valid employee username.', 'A new employee account needs a password of at least 6 characters.', 'Employee ID is already in use.', 'RFID UID is already assigned.', 'Username is already in use.', 'Select a valid schedule effective date.', 'Choose an active schedule valid for the selected effective date.', 'Employee was not found.', 'Invalid break or lunch event.', 'Select an active employee.', 'Record Time In before recording a break or lunch.', 'Record BREAK START before BREAK END.', 'Record LUNCH START before LUNCH END.', 'Record BREAK END before starting another attendance event.', 'Record LUNCH END before starting another attendance event.', 'Attendance is already closed.', 'Finish the current break or lunch before recording time-out.', 'An open attendance record from an earlier day needs administrator review.', 'Attendance reconciliation is available for completed dates only.', 'Wait until every applicable shift has ended before reconciling this date.', 'A reason is required for every attendance correction.', 'Select a valid corrected attendance status.', 'Attendance record was not found.', 'You can only request corrections for your own attendance.', 'Enter valid corrected time values.', 'Corrected time-out cannot be before time-in.', 'A pending correction already exists for this attendance record.', 'Invalid correction decision.', 'A rejection reason is required.', 'This correction is no longer pending.']);
    $message = in_array($e->getMessage(), $known, true) || strpos($e->getMessage(), 'Upload') === 0 || strpos($e->getMessage(), 'The uploaded') === 0 || strpos($e->getMessage(), 'Attachments') === 0 || strpos($e->getMessage(), 'Profile images') === 0 || strpos($e->getMessage(), 'This leave') === 0 || strpos($e->getMessage(), 'Enter a valid') === 0 || strpos($e->getMessage(), 'Select a valid') === 0 || strpos($e->getMessage(), 'Complete the schedule fields') === 0 ? $e->getMessage() : 'Unable to save this change. Check for duplicate values and try again.';
    if (!in_array($e->getMessage(), $known, true) && strpos($e->getMessage(), 'Upload') !== 0 && strpos($e->getMessage(), 'The uploaded') !== 0 && strpos($e->getMessage(), 'Attachments') !== 0 && strpos($e->getMessage(), 'Profile images') !== 0 && strpos($e->getMessage(), 'This leave') !== 0 && strpos($e->getMessage(), 'Enter a valid') !== 0 && strpos($e->getMessage(), 'Select a valid') !== 0 && strpos($e->getMessage(), 'Complete the schedule fields') !== 0)
        error_log('SmartTrack action failed: ' . $e->getMessage());
    $_SESSION['flash'] = $message;
    $back = 'dashboard.php';
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $refererPath = $referer ? parse_url($referer, PHP_URL_PATH) : null;
    if ($refererPath && basename($refererPath) === 'dashboard.php' && (!isset(parse_url($referer)['host']) || strcasecmp(parse_url($referer, PHP_URL_HOST), $_SERVER['HTTP_HOST'] ?? '') === 0))
        $back = $referer;
    header('Location:' . $back);
    exit;
}
?>