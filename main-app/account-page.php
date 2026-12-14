<?php
$accountSchedule = $employee ? scheduleForEmployee($empId, $employee['department'], date('Y-m-d')) : null;
$accountCredit = $employee ? (rows('SELECT allocated,used FROM employee_leave_credits WHERE employee_id=?', [$empId])[0] ?? ['allocated' => 0, 'used' => 0]) : null;
?>
<section class="content">
    <h2>My Account</h2>
    <p class="muted">Update your personal details and profile picture, review your account, and change your password.
    </p>
    <div class="account-profile">
        <?= avatar($_SESSION['user_id'], $self['profile_picture'], $_SESSION['full_name']) ?>
        <div>
            <h3><?= h($_SESSION['full_name']) ?></h3>
            <p><?= h($_SESSION['username']) ?> · <?= h(ucfirst($_SESSION['role'])) ?></p>
        </div>
    </div>
    <form class="form-grid account-form" enctype="multipart/form-data" method="post" action="action.php">
        <input type="hidden" name="action" value="save_profile">
        <label>Full name <span class="required-mark">*</span><input name="full_name" maxlength="120" required
                value="<?= h($_SESSION['full_name']) ?>"></label>
        <label>First name<input name="first_name" maxlength="80" value="<?= h($self['first_name'] ?? '') ?>"></label>
        <label>Middle name<input name="middle_name" maxlength="80" value="<?= h($self['middle_name'] ?? '') ?>"></label>
        <label>Last name<input name="last_name" maxlength="80" value="<?= h($self['last_name'] ?? '') ?>"></label>
        <label>Date of birth<input type="date" name="date_of_birth" max="<?= date('Y-m-d') ?>"
                value="<?= h($self['date_of_birth'] ?? '') ?>"></label>
        <label>Contact number<input name="contact_number" maxlength="40" autocomplete="tel"
                value="<?= h($self['contact_number'] ?? '') ?>"></label>
        <label>Email address<input type="email" name="email_address" maxlength="254" autocomplete="email"
                value="<?= h($self['email_address'] ?? '') ?>"></label>
        <label class="wide-field">Complete address<textarea name="physical_address" maxlength="500"
                rows="2"><?= h($self['physical_address'] ?? '') ?></textarea></label>
        <?php if ($employee): ?>
            <label>Emergency contact name<input name="emergency_contact_name" maxlength="120" autocomplete="name"
                    value="<?= h($employee['emergency_contact_name'] ?? '') ?>"></label>
            <label>Emergency contact relationship<input name="emergency_contact_relationship" maxlength="80"
                    value="<?= h($employee['emergency_contact_relationship'] ?? '') ?>"></label>
            <label>Emergency contact number<input name="emergency_contact_number" maxlength="40" autocomplete="tel"
                    value="<?= h($employee['emergency_contact_number'] ?? '') ?>"></label>
        <?php endif; ?>
        <label>Profile picture (JPG, PNG, WebP · max 3 MB)<input type="file" name="profile_picture"
                accept="image/jpeg,image/png,image/webp"></label>
        <?php if (!empty($self['profile_picture']) || !empty($self['profile_picture_mime'])): ?><label class="check-label"><input type="checkbox"
                    name="remove_profile_picture" value="1"> Remove profile picture</label><?php endif; ?>
        <label>Username <span class="required-mark">*</span><input name="username" maxlength="50" required
                value="<?= h($_SESSION['username']) ?>" autocomplete="username"></label>
        <label>New password<input type="password" name="password" minlength="6" autocomplete="new-password"
                placeholder="Leave blank to keep your current password"></label>
        <label>Confirm new password<input type="password" name="confirm_password" minlength="6"
                autocomplete="new-password" placeholder="Enter the new password again"></label>
        <p class="field-help account-password-help">Leave both password fields blank to keep your current password. If
            updating, enter a matching new password of at least six characters.</p>
        <?php if ($employee): ?>
            <div class="panel account-employment">
                <h3>Employment information</h3>
                <p><b>Employee ID:</b> <?= h($employee['employee_code']) ?></p>
                <p><b>Department:</b> <?= h($employee['department']) ?></p>
                <p><b>Position:</b> <?= h($employee['position'] ?? 'Not set') ?></p>
                <p><b>Employment type:</b> <?= h($employee['employment_type'] ?? 'Not set') ?></p>
                <p><b>Employment status:</b> <?= h(ucfirst($employee['status'])) ?></p>
                <p><b>Date hired:</b>
                    <?= !empty($employee['date_hired']) ? h(date('M j, Y', strtotime($employee['date_hired']))) : 'Not set' ?></p>
                <p><b>RFID card:</b> <?= h(substr($employee['rfid_uid'], 0, 2) . '••••' . substr($employee['rfid_uid'], -2)) ?></p>
                <p><b>Assigned schedule:</b> <?= h($accountSchedule['name']) ?> ·
                    <?= h(fmt12($accountSchedule['time_in'])) ?>–<?= h(fmt12($accountSchedule['time_out'])) ?></p>
                <p><b>Leave credits:</b>
                    <?= h(number_format(max(0, (float) $accountCredit['allocated'] - (float) $accountCredit['used']), 2)) ?>
                    remaining of <?= h(number_format((float) $accountCredit['allocated'], 2)) ?>;
                    <?= h(number_format((float) $accountCredit['used'], 2)) ?> used.</p>
            </div>
        <?php endif; ?>
        <div class="panel account-metadata">
            <h3>Account information</h3>
            <p><b>Role:</b> <?= h(ucfirst($_SESSION['role'])) ?></p>
            <p><b>Account status:</b> <?= h(ucfirst($self['status'])) ?></p>
            <p><b>Date created:</b>
                <?= !empty($self['created_at']) ? h(date('M j, Y', strtotime($self['created_at']))) : 'Not available' ?></p>
            <p><b>Last login:</b>
                <?= !empty($self['last_login_at']) ? h(date('M j, Y g:i A', strtotime($self['last_login_at']))) : 'Not recorded' ?>
            </p>
        </div>
        <div class="form-actions"><button>Save changes</button></div>
    </form>
</section>