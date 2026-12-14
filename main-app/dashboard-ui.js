(() => {
    const content = document.querySelector('.content');
    if (!content) return;

    const page = new URLSearchParams(window.location.search).get('page') || 'dashboard';
    content.dataset.page = page;
    const userSummary = content.parentElement?.querySelector('.user-summary');
    const userLabel = userSummary?.textContent.trim() || '';
    const isAdmin = userLabel.endsWith('ADMIN');
    if (userSummary) {
        const roleSeparator = userLabel.lastIndexOf('|');
        if (roleSeparator >= 0) {
            const avatar = userSummary.querySelector('.avatar');
            const name = document.createElement('span');
            name.className = 'user-summary-name';
            name.textContent = userLabel.slice(0, roleSeparator).trim();
            const role = document.createElement('span');
            role.className = 'user-summary-role';
            role.textContent = userLabel.slice(roleSeparator + 1).trim();
            userSummary.replaceChildren();
            if (avatar) userSummary.append(avatar);
            userSummary.append(name, role);
        }
    }
    if (userSummary && !userSummary.closest('a')) {
        const accountLink = document.createElement('a');
        accountLink.className = 'account-shortcut';
        accountLink.href = 'dashboard.php?page=account';
        accountLink.setAttribute('aria-label', `Open account for ${userLabel}`);
        userSummary.replaceWith(accountLink);
        accountLink.append(userSummary);
    }
    const descriptions = {
        dashboard: 'A quick view of attendance and the next useful actions for your account.',
        rfid: 'Record employee time-in and time-out, manage manual attendance, and review attendance rules.',
        employees: 'Add employees, connect their accounts, and manage RFID card details.',
        admins: 'Manage administrator accounts and keep access limited to trusted staff.',
        settings: 'Manage the default attendance rules used when no schedule is assigned.',
        manual_rfid: 'Use manual entry only when the physical RFID reader is unavailable.',
        records: 'Search attendance entries and review their status and submission method.',
        reports: 'Filter attendance totals by date range and review the status breakdown.',
        leave: isAdmin
            ? 'Review leave requests, manage employee balances, and configure leave types.'
            : 'Review your requests, check leave credits, and submit a new application.',
        leave_credits: 'Review leave requests, manage employee balances, and configure leave types.',
        leave_types: 'Review leave requests, manage employee balances, and configure leave types.',
        schedules: 'Create shifts, assign them by employee or department, and manage holidays.',
        account: 'Update your sign-in details, profile picture, and employee information.'
    };
    const titles = {
        dashboard: 'Dashboard',
        rfid: 'RFID attendance',
        employees: 'Employees',
        admins: 'Administrator accounts',
        settings: 'Attendance rules',
        manual_rfid: 'Manual attendance',
        records: isAdmin ? 'Attendance records' : 'My attendance',
        reports: 'Attendance reports',
        leave: 'Leave management',
        leave_credits: 'Leave management',
        leave_types: 'Leave management',
        schedules: 'Work schedules and holidays',
        account: 'My account'
    };

    const title = content.querySelector('h2');
    if (title) {
        title.classList.add('page-title');
        title.textContent = titles[page] || title.textContent;
        const next = title.nextElementSibling;
        if (next?.classList.contains('muted')) {
            next.classList.add('page-description');
            if (['leave', 'leave_credits', 'leave_types'].includes(page)) {
                next.textContent = descriptions[page];
            }
        } else {
            const description = document.createElement('p');
            description.className = 'page-description';
            description.textContent = descriptions[page] || '';
            title.insertAdjacentElement('afterend', description);
        }
    }

    const acronymLabels = {rfid: 'RFID', uid: 'UID', id: 'ID', pdf: 'PDF', jpg: 'JPG', png: 'PNG', webp: 'WebP', am: 'AM', pm: 'PM'};
    function polishLabel(element) {
        Array.from(element.childNodes).forEach(node => {
            if (node.nodeType !== Node.TEXT_NODE) return;
            node.textContent = node.textContent.replace(/\b[A-Z][A-Z0-9]*\b/g, word =>
                acronymLabels[word.toLowerCase()] || (word.charAt(0) + word.slice(1).toLowerCase())
            );
        });
    }
    content.querySelectorAll('label, th, option, button, h3, .quick-links a, a.action-button, a.small-button, a.button')
        .forEach(element => {
            if (!element.matches('.account-profile h3')) polishLabel(element);
        });

    if (page === 'dashboard') {
        content.querySelectorAll('.panel p').forEach(paragraph => {
            const label = paragraph.querySelector('b')?.textContent.trim().toLowerCase();
            if (label === 'role:' || label === 'scheduled time-in:') paragraph.remove();
        });
        const quickLinks = content.querySelector(':scope > .quick-links');
        if (quickLinks) {
            const links = Array.from(quickLinks.querySelectorAll('a'));
            const workflow = isAdmin
                ? [
                    ['dashboard.php?page=employees', 'Register employees'],
                    ['dashboard.php?page=schedules', 'Assign schedules'],
                    ['dashboard.php?page=rfid', 'Open RFID attendance']
                ]
                : [
                    ['dashboard.php?page=account', 'View my schedule'],
                    ['dashboard.php?page=records', 'View my attendance'],
                    ['dashboard.php?page=leave', 'Request leave']
                ];
            links.forEach((link, index) => {
                if (!workflow[index]) return;
                link.href = workflow[index][0];
                link.textContent = workflow[index][1];
            });
            const note = document.createElement('p');
            note.className = 'workflow-note';
            note.textContent = isAdmin
                ? 'Start with employee setup, assign schedules, then monitor scans. Attendance records, leave, and reports are available from the navigation.'
                : 'Check your schedule, use your assigned RFID card, and review attendance or leave requests here.';
            quickLinks.after(note);
        }
    }

    let modalSequence = 0;
    function createFormModal(form, titleText, description, editing, triggerText, cancelHref) {
        modalSequence += 1;
        const id = `form-modal-${modalSequence}`;
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'button modal-trigger';
        trigger.textContent = triggerText;

        const dialog = document.createElement('dialog');
        dialog.className = 'app-modal';
        dialog.setAttribute('aria-labelledby', `${id}-title`);

        const header = document.createElement('div');
        header.className = 'app-modal-header';
        const heading = document.createElement('h2');
        heading.id = `${id}-title`;
        heading.textContent = titleText;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'modal-close';
        close.textContent = 'Close';
        header.append(heading, close);

        const hint = document.createElement('p');
        hint.className = 'app-modal-description';
        hint.textContent = description;
        form.classList.remove('inline');
        form.classList.add('form-grid');
        form.classList.add('modal-form');
        const actions = form.querySelector('.form-actions') || document.createElement('div');
        actions.classList.add('form-actions', 'modal-actions');
        if (!actions.parentElement) form.append(actions);
        const existingCancel = actions.querySelector('a.button.secondary');
        if (existingCancel) {
            cancelHref = existingCancel.href;
            existingCancel.remove();
        }
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'button secondary modal-cancel';
        cancel.textContent = 'Cancel';
        actions.append(cancel);

        form.before(trigger);
        dialog.append(header, hint, form);
        document.body.append(dialog);

        function closeModal() {
            form.reset();
            if (dialog.open) dialog.close();
            if (editing && cancelHref) window.location.href = cancelHref;
        }
        trigger.addEventListener('click', () => {
            dialog.showModal();
            form.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
        });
        close.addEventListener('click', closeModal);
        cancel.addEventListener('click', closeModal);
        dialog.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });
        dialog.addEventListener('close', () => form.reset());
        if (editing) dialog.showModal();
        return {trigger, dialog, form};
    }

    function modalizeForm(action, titleText, description, editTitle) {
        const form = Array.from(content.querySelectorAll('form')).find(candidate =>
            !candidate.closest('table') &&
            candidate.querySelector('input[name="action"]')?.value === action &&
            (action !== 'manual_mode' || candidate.querySelector('input[name="mode"]')?.value === 'enable')
        );
        if (!form) return;

        const recordId = form.querySelector('input[name="id"]')?.value;
        const editing = Number(recordId) > 0;
        const existingCancel = form.querySelector('.form-actions a.button.secondary');
        const modal = createFormModal(
            form,
            editing && editTitle ? editTitle : titleText,
            description,
            editing,
            editing ? editTitle || titleText : titleText,
            existingCancel?.href || ''
        );
        if (modal) modal.trigger.dataset.formAction = action;
        return modal;
    }

    modalizeForm('employee_save', 'Add an employee', 'Enter employee, account, and RFID card details.', 'Edit employee');
    modalizeForm('admin_save', 'Add an administrator', 'Only give administrator access to trusted staff.', 'Edit administrator');
    modalizeForm('save_settings', 'Edit attendance rules', 'Changes apply to future attendance scans and do not rewrite past records.', 'Edit attendance rules');
    modalizeForm('manual_mode', 'Confirm manual attendance access', 'Enter your administrator password to activate manual attendance.', 'Confirm manual attendance access');
    modalizeForm('manual_attendance', 'Record manual attendance', 'Enter the employee UID and why the physical scanner is unavailable.', 'Record manual attendance');
    modalizeForm('leave_submit', 'Apply for leave', 'Choose the dates and leave type, then provide a short reason.', '');
    modalizeForm('leave_type_save', 'Add a leave type', 'Set credit rules and any document requirement.', 'Edit leave type');
    modalizeForm('schedule_save', 'Create a work schedule', 'Choose a shift template, then adjust its times and working days.', 'Edit work schedule');
    modalizeForm('schedule_assign', 'Assign a schedule', 'Choose one employee or one department and an effective date range.', '');
    const holidayModal = modalizeForm('holiday_save', 'Add a holiday', 'Choose the date and enter the holiday name.', 'Edit holiday');
    modalizeForm('reconcile_attendance', 'Reconcile a completed date', 'This adds missing absence, rest-day, or holiday rows without replacing existing attendance.', '');

    const employeeForm = Array.from(document.querySelectorAll('form')).find(form =>
        form.querySelector('input[name="action"]')?.value === 'employee_save'
    );
    [
        ['department', '[data-department-custom]', 'department_custom'],
        ['position', '[data-position-custom]', 'position_custom'],
        ['employment_type', '[data-employment-type-custom]', 'employment_type_custom']
    ].forEach(([selectName, fieldSelector, inputName]) => {
        const select = employeeForm?.querySelector(`select[name="${selectName}"]`);
        const customField = employeeForm?.querySelector(fieldSelector);
        const customInput = customField?.querySelector(`input[name="${inputName}"]`);
        if (!select || !customField || !customInput) return;

        const syncCustomField = () => {
            const showCustomField = select.value === '__custom__';
            customField.hidden = !showCustomField;
            customInput.disabled = !showCustomField;
            customInput.required = showCustomField;
        };
        select.addEventListener('change', syncCustomField);
        employeeForm.addEventListener('reset', () => setTimeout(syncCustomField, 0));
        syncCustomField();
    });

    if (page === 'records') {
        const dialog = content.querySelector('#attendanceCorrectionDialog');
        const form = dialog?.querySelector('.correction-form');
        const closeButtons = dialog?.querySelectorAll('[data-correction-close]') || [];
        if (dialog && form) {
            const attendanceId = form.querySelector('[name="attendance_id"]');
            const status = form.querySelector('[name="requested_status"]');
            const timeIn = form.querySelector('[name="requested_time_in"]');
            const timeOut = form.querySelector('[name="requested_time_out"]');
            const reason = form.querySelector('[name="reason"]');

            content.querySelectorAll('.correction-trigger').forEach(button => {
                button.addEventListener('click', () => {
                    attendanceId.value = button.dataset.attendanceId || '';
                    status.value = button.dataset.status || 'PRESENT';
                    timeIn.value = button.dataset.timeIn || '';
                    timeOut.value = button.dataset.timeOut || '';
                    reason.value = '';
                    dialog.showModal();
                    status.focus();
                });
            });

            closeButtons.forEach(button => button.addEventListener('click', () => dialog.close()));
            dialog.addEventListener('close', () => form.reset());
        }
    }

    if (page === 'schedules' && holidayModal) {
        const holidayTable = Array.from(content.querySelectorAll('.table-wrap table')).find(table => {
            const headers = Array.from(table.rows[0]?.cells || []).map(cell => cell.textContent.trim().toLowerCase());
            return headers.includes('date') && headers.includes('holiday');
        });
        if (holidayTable) {
            const dateInput = holidayModal.form.querySelector('input[name="holiday_date"]');
            const nameInput = holidayModal.form.querySelector('input[name="name"]');
            let originalDate = holidayModal.form.querySelector('input[name="original_date"]');
            if (!originalDate) {
                originalDate = document.createElement('input');
                originalDate.type = 'hidden';
                originalDate.name = 'original_date';
                holidayModal.form.append(originalDate);
            }
            const header = document.createElement('th');
            header.textContent = 'Actions';
            holidayTable.rows[0].append(header);
            Array.from(holidayTable.rows).slice(1).forEach(row => {
                if (!row.cells[0] || row.cells[0].colSpan > 1) return;
                const date = row.cells[0].textContent.trim();
                const name = row.cells[1]?.textContent.trim() || '';
                const cell = row.insertCell(-1);
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'small-button';
                edit.textContent = 'Edit';
                edit.addEventListener('click', () => {
                    dateInput.value = date;
                    nameInput.value = name;
                    originalDate.value = date;
                    holidayModal.dialog.querySelector('.app-modal-header h2').textContent = 'Edit holiday';
                    holidayModal.dialog.showModal();
                    dateInput.focus();
                });
                cell.append(edit);
            });
            holidayModal.dialog.addEventListener('close', () => {
                holidayModal.dialog.querySelector('.app-modal-header h2').textContent = 'Add a holiday';
            });
        }
    }

    function requireConfirmation(form, message) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            pendingConfirm = null;
            pendingForm = form;
            document.getElementById('confirmMessage').textContent = message;
            document.getElementById('confirmProceed').textContent = 'CONFIRM';
            confirmModal.hidden = false;
            document.getElementById('confirmProceed').focus();
        });
    }

    content.querySelectorAll('form.reject-form').forEach(form => {
        const reason = form.querySelector('input[name="rejection_reason"]');
        const submit = form.querySelector('button');
        const employee = form.closest('tr')?.cells[0]?.textContent.trim() || 'this request';
        if (!reason || !submit) return;
        const label = document.createElement('label');
        label.textContent = 'Reason for rejection';
        label.append(reason);
        form.insertBefore(label, submit);
        submit.textContent = 'Confirm rejection';
        createFormModal(form, `Reject leave for ${employee}`, 'A rejection reason is required and will be included in the leave history.', false, 'Reject');
    });

    content.querySelectorAll('form').forEach(form => {
        if (form.hasAttribute('data-confirm-form')) return;
        const action = form.querySelector('input[name="action"]')?.value;
        const buttonText = form.querySelector('button')?.textContent.trim() || '';
        if (action === 'manual_mode' && form.querySelector('input[name="mode"]')?.value === 'disable') {
            requireConfirmation(form, 'Deactivate manual attendance entry for this session?');
        } else if (action === 'leave_cancel') {
            requireConfirmation(form, 'Cancel this pending leave application?');
        } else if (action === 'schedule_end_assignment') {
            requireConfirmation(form, 'End this schedule assignment on the selected date?');
        } else if (['employee_status', 'admin_status'].includes(action) && /deactivate/i.test(buttonText)) {
            requireConfirmation(form, 'Deactivate this account? The employee or administrator will no longer be able to sign in.');
        }
    });

    content.querySelectorAll('form input[name="action"][value="leave_credit_update"]').forEach(actionInput => {
        const form = actionInput.form;
        const row = form?.closest('tr');
        const allocation = form?.querySelector('input[name="allocated"]');
        const submit = form?.querySelector('button[type="submit"], button:not([type])');
        if (!form || !row || !allocation || !submit) return;

        const employee = row.cells[0]?.textContent.trim() || 'employee';
        form.classList.remove('inline');
        form.classList.add('form-grid');
        const label = document.createElement('label');
        label.textContent = 'Allocated leave days';
        label.append(allocation);
        const actions = document.createElement('div');
        actions.className = 'form-actions';
        actions.append(submit);
        form.append(label, actions);
        const modal = createFormModal(form, `Edit leave credits for ${employee}`, 'The allocation cannot be lower than credits already used.', false, 'Edit credits');
        modal.trigger.dataset.formAction = 'leave_credit_update';
    });

    const activitySource = document.getElementById('dashboardActivity');
    if (page === 'dashboard' && activitySource) {
        let activity = [];
        try {
            activity = JSON.parse(activitySource.textContent || '[]');
        } catch (error) {
            console.error('Unable to read dashboard attendance activity.', error);
        }

        const section = document.createElement('section');
        section.className = 'section-card dashboard-activity';
        const header = document.createElement('div');
        header.className = 'section-heading';
        const headingGroup = document.createElement('div');
        const heading = document.createElement('h3');
        heading.textContent = isAdmin ? 'Recent attendance' : 'Your recent attendance';
        const hint = document.createElement('p');
        hint.className = 'muted';
        hint.textContent = 'The latest attendance records available to your account.';
        headingGroup.append(heading, hint);
        header.append(headingGroup);
        section.append(header);

        if (activity.length) {
            const tableWrap = document.createElement('div');
            tableWrap.className = 'table-wrap';
            const table = document.createElement('table');
            table.className = 'activity-table';
            const headerRow = document.createElement('tr');
            (isAdmin ? ['Employee', 'Employee ID', 'Date', 'Time in', 'Status'] : ['Date', 'Time in', 'Status'])
                .forEach(label => {
                    const cell = document.createElement('th');
                    cell.textContent = label;
                    headerRow.append(cell);
                });
            table.append(headerRow);
            activity.forEach(record => {
                const row = document.createElement('tr');
                const values = isAdmin
                    ? [record.full_name, record.employee_code, record.attendance_date, record.time_in || 'Not recorded', record.attendance_status]
                    : [record.attendance_date, record.time_in || 'Not recorded', record.attendance_status];
                values.forEach(value => {
                    const cell = document.createElement('td');
                    cell.textContent = value || '—';
                    row.append(cell);
                });
                table.append(row);
            });
            tableWrap.append(table);
            section.append(tableWrap);
        } else {
            const empty = document.createElement('p');
            empty.className = 'empty-state';
            empty.textContent = 'No attendance activity is available yet.';
            section.append(empty);
        }
        content.append(section);

        const livePanel = document.querySelector('[data-live-attendance]');
        const liveMessage = livePanel?.querySelector('[data-live-status-message]');
        const liveTableWrap = livePanel?.querySelector('[data-live-status-table]');
        let hasLiveAttendance = false;
        const refreshLiveAttendance = async () => {
            if (!livePanel || !liveMessage || !liveTableWrap) return;
            try {
                const response = await fetch('attendance_status.php', {
                    credentials: 'same-origin',
                    headers: {'Accept': 'application/json'}
                });
                if (!response.ok) throw new Error(`Attendance status request failed (${response.status}).`);
                const payload = await response.json();
                if (!Array.isArray(payload.records) || !payload.server_time) {
                    throw new Error('Attendance status response was incomplete.');
                }
                if (!payload.records.length) {
                    liveTableWrap.replaceChildren();
                    liveTableWrap.hidden = true;
                    liveMessage.textContent = isAdmin
                        ? 'No active employees are available.'
                        : 'No active employee profile is linked to this account.';
                    hasLiveAttendance = true;
                    return;
                }

                const table = document.createElement('table');
                table.className = 'activity-table';
                const labels = isAdmin
                    ? ['Employee', 'Employee ID', 'Department', 'Status', 'Time in', 'Last activity']
                    : ['Your status', 'Time in', 'Last activity'];
                const header = document.createElement('tr');
                labels.forEach(label => {
                    const cell = document.createElement('th');
                    cell.textContent = label;
                    header.append(cell);
                });
                table.append(header);
                payload.records.forEach(record => {
                    const row = document.createElement('tr');
                    const values = isAdmin
                        ? [record.employee, record.employee_code, record.department, record.status, record.time_in, record.updated_at || '—']
                        : [record.status, record.time_in, record.updated_at || '—'];
                    values.forEach((value, index) => {
                        const cell = document.createElement('td');
                        if ((isAdmin && index === 3) || (!isAdmin && index === 0)) {
                            const pill = document.createElement('span');
                            pill.className = `status-pill status-${String(value).toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;
                            pill.textContent = value || '—';
                            cell.append(pill);
                        } else {
                            cell.textContent = value || '—';
                        }
                        row.append(cell);
                    });
                    table.append(row);
                });
                liveTableWrap.replaceChildren(table);
                liveTableWrap.hidden = false;
                liveMessage.textContent = `Last refreshed at ${new Date(payload.server_time).toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'})}.`;
                hasLiveAttendance = true;
            } catch (error) {
                console.error('Unable to refresh live attendance status.', error);
                liveMessage.textContent = hasLiveAttendance
                    ? 'Status refresh failed. Previously loaded information remains visible.'
                    : 'Attendance status could not be loaded. Refresh this page or sign in again.';
            }
        };
        refreshLiveAttendance();
        window.setInterval(() => {
            if (!document.hidden) refreshLiveAttendance();
        }, 30000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshLiveAttendance();
        });
    }

    function enhanceTable(wrapper) {
        const table = wrapper.querySelector('table');
        if (!table || table.rows.length < 2) return;

        const headerCells = Array.from(table.rows[0].cells);
        if (!headerCells.some(cell => cell.tagName === 'TH')) return;

        const rows = Array.from(table.rows).slice(1);
        const dataRows = rows.filter(row => !row.querySelector('td[colspan]'));
        if (!dataRows.length) return;

        const statusIndex = headerCells.findIndex(cell => /status/i.test(cell.textContent));
        const dateIndex = headerCells.findIndex(cell => /\bdates?\b|\beffective\b/i.test(cell.textContent));
        if (statusIndex >= 0) {
            dataRows.forEach(row => {
                const cell = row.cells[statusIndex];
                if (!cell) return;
                const value = cell.textContent.trim();
                if (!value || cell.querySelector('.status-pill')) return;
                const pill = document.createElement('span');
                pill.className = `status-pill status-${value.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;
                pill.textContent = value;
                cell.replaceChildren(pill);
            });
        }

        const toolbar = document.createElement('div');
        toolbar.className = 'table-toolbar';
        const searchLabel = document.createElement('label');
        searchLabel.className = 'table-search-label';
        searchLabel.textContent = 'Search this list';
        const search = document.createElement('input');
        search.type = 'search';
        search.placeholder = 'Name, date, or keyword';
        searchLabel.append(search);
        toolbar.append(searchLabel);

        let statusFilter = null;
        if (statusIndex >= 0) {
            const values = [...new Set(dataRows.map(row => row.cells[statusIndex]?.textContent.trim()).filter(Boolean))].sort();
            if (values.length > 1) {
                const label = document.createElement('label');
                label.className = 'table-filter-label';
                label.textContent = 'Status';
                statusFilter = document.createElement('select');
                statusFilter.setAttribute('aria-label', 'Filter by status');
                const all = document.createElement('option');
                all.value = '';
                all.textContent = 'All statuses';
                statusFilter.append(all);
                values.forEach(value => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = value;
                    statusFilter.append(option);
                });
                label.append(statusFilter);
                toolbar.append(label);
            }
        }

        let fromDate = null;
        let toDate = null;
        if (dateIndex >= 0) {
            const dateGroup = document.createElement('div');
            dateGroup.className = 'table-date-filters';
            [['From', 'from'], ['To', 'to']].forEach(([text, name]) => {
                const label = document.createElement('label');
                label.textContent = text;
                const input = document.createElement('input');
                input.type = 'date';
                input.setAttribute('aria-label', `${text} date`);
                label.append(input);
                dateGroup.append(label);
                if (name === 'from') fromDate = input;
                else toDate = input;
            });
            toolbar.append(dateGroup);
        }

        const pageSizeLabel = document.createElement('label');
        pageSizeLabel.className = 'table-page-size';
        pageSizeLabel.textContent = 'Rows';
        const pageSize = document.createElement('select');
        [10, 25, 50].forEach(size => {
            const option = document.createElement('option');
            option.value = String(size);
            option.textContent = String(size);
            pageSize.append(option);
        });
        pageSize.value = '10';
        pageSizeLabel.append(pageSize);
        toolbar.append(pageSizeLabel);
        wrapper.before(toolbar);

        const footer = document.createElement('div');
        footer.className = 'table-pagination';
        const summary = document.createElement('span');
        summary.setAttribute('aria-live', 'polite');
        const previous = document.createElement('button');
        previous.type = 'button';
        previous.textContent = 'Previous';
        const next = document.createElement('button');
        next.type = 'button';
        next.textContent = 'Next';
        footer.append(summary, previous, next);
        wrapper.after(footer);

        let currentPage = 0;
        function rowDate(row) {
            const text = row.cells[dateIndex]?.textContent || '';
            return text.match(/\d{4}-\d{2}-\d{2}/)?.[0] || '';
        }
        function render() {
            const query = search.value.trim().toLowerCase();
            const selectedStatus = statusFilter?.value || '';
            const start = fromDate?.value || '';
            const end = toDate?.value || '';
            const matching = dataRows.filter(row => {
                const textMatches = !query || row.textContent.toLowerCase().includes(query);
                const statusMatches = !selectedStatus || row.cells[statusIndex]?.textContent.trim() === selectedStatus;
                const date = dateIndex >= 0 ? rowDate(row) : '';
                const startMatches = !start || !date || date >= start;
                const endMatches = !end || !date || date <= end;
                return textMatches && statusMatches && startMatches && endMatches;
            });
            const size = Number(pageSize.value);
            const pageCount = Math.max(1, Math.ceil(matching.length / size));
            currentPage = Math.min(currentPage, pageCount - 1);
            dataRows.forEach(row => { row.hidden = true; });
            const first = currentPage * size;
            matching.slice(first, first + size).forEach(row => { row.hidden = false; });
            summary.textContent = matching.length
                ? `Showing ${first + 1}–${Math.min(first + size, matching.length)} of ${matching.length}`
                : 'No matching records';
            previous.disabled = currentPage === 0;
            next.disabled = currentPage >= pageCount - 1;
            let empty = table.querySelector('.table-no-results');
            if (!matching.length) {
                if (!empty) {
                    empty = document.createElement('tr');
                    empty.className = 'table-no-results';
                    const cell = document.createElement('td');
                    cell.colSpan = headerCells.length;
                    cell.className = 'empty-state';
                    cell.textContent = 'No records match these filters.';
                    empty.append(cell);
                    table.append(empty);
                }
                empty.hidden = false;
            } else if (empty) {
                empty.hidden = true;
            }
        }

        [search, pageSize, statusFilter, fromDate, toDate].filter(Boolean).forEach(input =>
            input.addEventListener('input', () => { currentPage = 0; render(); })
        );
        previous.addEventListener('click', () => { currentPage = Math.max(0, currentPage - 1); render(); });
        next.addEventListener('click', () => { currentPage += 1; render(); });
        render();
    }

    content.querySelectorAll('.table-wrap').forEach(enhanceTable);

    function directChildren(selector) {
        return Array.from(content.children).filter(element => element.matches(selector));
    }

    function tableGroup(wrapper) {
        if (!wrapper) return [];
        const nodes = [];
        if (wrapper.previousElementSibling?.classList.contains('table-toolbar')) nodes.push(wrapper.previousElementSibling);
        nodes.push(wrapper);
        if (wrapper.nextElementSibling?.classList.contains('table-pagination')) nodes.push(wrapper.nextElementSibling);
        return nodes;
    }

    function tableAt(index) {
        return Array.from(content.querySelectorAll('.table-wrap')).filter(wrapper =>
            wrapper.closest('.content') === content
        )[index] || null;
    }

    function formTrigger(action) {
        return content.querySelector(`.modal-trigger[data-form-action="${action}"]`);
    }

    function heading(text) {
        return directChildren('h3').find(element => element.textContent.trim().toLowerCase() === text.toLowerCase());
    }

    function buildTabs(groups, activeId, label) {
        if (groups.length < 2) return;
        const titleNode = content.querySelector(':scope > h2');
        const description = content.querySelector(':scope > .page-description');
        const structural = new Set([titleNode, description].filter(Boolean));
        const tablist = document.createElement('div');
        tablist.className = 'page-tablist';
        tablist.setAttribute('role', 'tablist');
        tablist.setAttribute('aria-label', label);
        const panels = document.createElement('div');
        panels.className = 'page-tab-panels';
        const assigned = new Set();
        const records = [];
        const prefix = `smarttrack-${page}-${++modalSequence}`;

        groups.forEach((group, index) => {
            const tabId = `${prefix}-tab-${group.id}`;
            const panelId = `${prefix}-panel-${group.id}`;
            const tab = document.createElement('button');
            tab.type = 'button';
            tab.className = 'page-tab';
            tab.id = tabId;
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', panelId);
            tab.setAttribute('aria-selected', String(group.id === activeId));
            tab.tabIndex = group.id === activeId ? 0 : -1;
            tab.textContent = group.label;

            const panel = document.createElement('section');
            panel.className = 'page-tab-panel';
            panel.id = panelId;
            panel.dataset.tabPanel = group.id;
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', tabId);
            panel.tabIndex = 0;
            panel.hidden = group.id !== activeId;

            (group.nodes || []).filter(Boolean).forEach(node => {
                if (node.parentElement === content && !assigned.has(node)) {
                    panel.append(node);
                    assigned.add(node);
                } else if (!node.parentElement) {
                    panel.append(node);
                }
            });
            tablist.append(tab);
            panels.append(panel);
            records.push({tab, panel});

            tab.addEventListener('click', () => activateTab(records, tab));
            tab.addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const tabs = records.map(record => record.tab);
                const current = tabs.indexOf(tab);
                const next = event.key === 'Home' ? 0
                    : event.key === 'End' ? tabs.length - 1
                        : (current + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                tabs[next].focus();
                activateTab(records, tabs[next]);
            });
        });

        const defaultPanel = records.find(record => record.tab.id.endsWith(`tab-${activeId}`))?.panel || records[0].panel;
        Array.from(content.children).forEach(node => {
            if (!structural.has(node) && !assigned.has(node) && node !== tablist && node !== panels) {
                defaultPanel.append(node);
            }
        });

        const insertionPoint = description || titleNode;
        if (insertionPoint?.parentElement === content) {
            content.insertBefore(tablist, insertionPoint.nextSibling);
        } else {
            content.prepend(tablist);
        }
        content.insertBefore(panels, tablist.nextSibling);
    }

    function activateTab(records, selectedTab) {
        records.forEach(({tab, panel}) => {
            const active = tab === selectedTab;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            panel.hidden = !active;
        });
    }

    function assignmentTable(source) {
        const wrapper = document.createElement('div');
        wrapper.className = 'table-wrap';
        const table = document.createElement('table');
        table.className = 'rfid-assignment-table';
        const head = document.createElement('tr');
        ['Employee', 'Employee ID', 'Department', 'RFID UID', 'Actions'].forEach(label => {
            const cell = document.createElement('th');
            cell.textContent = label;
            head.append(cell);
        });
        table.append(head);
        Array.from(source?.rows || []).slice(1).forEach(sourceRow => {
            if (!sourceRow.cells[0] || sourceRow.cells[0].colSpan > 1) return;
            const row = document.createElement('tr');
            const employee = sourceRow.cells[0].querySelector('span')?.textContent.trim()
                || sourceRow.cells[0].textContent.trim();
            [employee, sourceRow.cells[1]?.textContent.trim(), sourceRow.cells[2]?.textContent.trim(), sourceRow.cells[3]?.textContent.trim()]
                .forEach(value => {
                    const cell = document.createElement('td');
                    cell.textContent = value || '—';
                    row.append(cell);
                });
            const actions = document.createElement('td');
            const sourceEdit = sourceRow.querySelector('a.action-button');
            if (sourceEdit) {
                const edit = document.createElement('a');
                edit.className = 'action-button';
                edit.href = sourceEdit.href;
                edit.textContent = 'Assign RFID';
                actions.append(edit);
            }
            row.append(actions);
            table.append(row);
        });
        if (table.rows.length === 1) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'empty-state';
            cell.textContent = 'No employees are available for RFID assignment.';
            row.append(cell);
            table.append(row);
        }
        wrapper.append(table);
        return wrapper;
    }

    if (page === 'dashboard') {
        const activity = content.querySelector(':scope > .dashboard-activity');
        const liveAttendance = document.querySelector('[data-live-attendance]');
        if (liveAttendance && liveAttendance.parentElement !== content) content.append(liveAttendance);
        const overview = directChildren('.stats, h3, .panel, .quick-links');
        buildTabs([
            {id: 'overview', label: 'Overview', nodes: overview},
            {id: 'recent', label: 'Recent Attendance', nodes: [activity]}
        ], 'overview', 'Dashboard sections');
    } else if (page === 'rfid' || page === 'settings') {
        const scanner = content.querySelector(':scope > [data-tab-section="scanner"]');
        const rules = content.querySelector(':scope > [data-tab-section="rules"]');
        buildTabs([
            {id: 'scanner', label: 'RFID Attendance', nodes: [scanner]},
            {id: 'rules', label: 'Attendance Rules', nodes: [rules]}
        ], page === 'settings' ? 'rules' : 'scanner', 'RFID attendance sections');
    } else if (page === 'employees') {
        const list = tableAt(0);
        const assignment = assignmentTable(list?.querySelector('table'));
        content.append(assignment);
        enhanceTable(assignment);
        buildTabs([
            {id: 'list', label: 'Employee List', nodes: tableGroup(list)},
            {id: 'register', label: 'Register Employee', nodes: [formTrigger('employee_save')]},
            {id: 'rfid', label: 'RFID Assignment', nodes: tableGroup(assignment)}
        ], 'list', 'Employee management sections');
    } else if (page === 'admins') {
        buildTabs([
            {id: 'accounts', label: 'Admin Accounts', nodes: tableGroup(tableAt(0))},
            {id: 'add', label: 'Add Administrator', nodes: [formTrigger('admin_save')]}
        ], 'accounts', 'Administrator account sections');
    } else if (page === 'manual_rfid') {
        const history = tableAt(0);
        const entryNodes = [
            ...directChildren('.notice, .panel'),
            formTrigger('manual_mode'),
            formTrigger('manual_attendance'),
            ...directChildren('form').filter(form => form.querySelector('input[name="action"][value="manual_mode"]'))
        ];
        buildTabs([
            {id: 'entry', label: 'Manual Attendance', nodes: entryNodes},
            {id: 'audit', label: 'Audit History', nodes: [heading('MANUAL ENTRY AUDIT HISTORY'), ...tableGroup(history)]}
        ], 'entry', 'Manual attendance sections');
    } else if (page === 'records') {
        const recordTable = tableAt(0);
        const correctionsTable = tableAt(1);
        const breakLunchTable = tableAt(2);
        const eventsTable = tableAt(3);
        const reconcile = formTrigger('reconcile_attendance');
        const breakLunchForm = content.querySelector(':scope > form input[name="action"][value="break_lunch_event"]')?.closest('form');
        const recordGroups = [
            {id: 'records', label: 'Attendance Records', nodes: [reconcile, ...tableGroup(recordTable)]},
            {id: 'corrections', label: 'Attendance Corrections', nodes: [heading('ATTENDANCE CORRECTIONS'), ...tableGroup(correctionsTable)]},
            {id: 'break-lunch', label: 'Break & Lunch', nodes: [heading('BREAK AND LUNCH'), directChildren('.attendance-break-intro')[0], breakLunchForm, ...tableGroup(breakLunchTable)]},
            {id: 'events', label: 'Event History', nodes: [heading('ATTENDANCE EVENT HISTORY'), ...tableGroup(eventsTable)]}
        ];
        buildTabs(recordGroups, 'records', 'Attendance sections');
    } else if (['leave', 'leave_credits', 'leave_types'].includes(page)) {
        const requests = directChildren('[data-leave-tab="requests"]')[0];
        const credits = directChildren('[data-leave-tab="credits"]')[0];
        const types = directChildren('[data-leave-tab="types"]')[0];
        const application = directChildren('[data-leave-tab="apply"]')[0];
        const groups = [
            {id: 'requests', label: 'Leave Requests', nodes: [requests]}
        ];
        if (isAdmin) {
            groups.push(
                {id: 'credits', label: 'Leave Credits', nodes: [credits]},
                {id: 'types', label: 'Leave Types', nodes: [types]}
            );
        } else {
            groups.push({id: 'apply', label: 'Apply for Leave', nodes: [application]});
        }
        const activeTab = isAdmin
            ? (page === 'leave_credits' ? 'credits' : page === 'leave_types' ? 'types' : 'requests')
            : (page === 'leave_credits' || page === 'leave_types' ? 'apply' : 'requests');
        buildTabs(groups, activeTab, 'Leave management sections');
    } else if (page === 'schedules') {
        buildTabs([
            {id: 'schedules', label: 'Work Schedules', nodes: [formTrigger('schedule_save'), ...tableGroup(tableAt(0))]},
            {id: 'assignments', label: 'Assignments & History', nodes: [heading('ASSIGN SCHEDULE'), formTrigger('schedule_assign'), heading('SCHEDULE ASSIGNMENT HISTORY'), ...tableGroup(tableAt(1)), heading('SCHEDULE CHANGE HISTORY'), ...tableGroup(tableAt(2))]},
            {id: 'holidays', label: 'Holidays', nodes: [heading('HOLIDAYS'), formTrigger('holiday_save'), ...tableGroup(tableAt(3))]}
        ], 'schedules', 'Schedule management sections');
    } else if (page === 'reports') {
        const reportCard = directChildren('.section-card')[0];
        buildTabs([
            {id: 'summary', label: 'Report Summary', nodes: [...directChildren('.report-filters, .report-period, .report-stats')]},
            {id: 'status', label: 'Attendance by Status', nodes: [reportCard]}
        ], 'summary', 'Report sections');
    } else if (page === 'account') {
        const form = content.querySelector(':scope > form');
        const profile = content.querySelector(':scope > .account-profile');
        const employeeDetails = form?.querySelector('.account-employment');
        const accountDetails = form?.querySelector('.account-metadata');
        if (form) {
            const labelFor = name => form.querySelector(`[name="${name}"]`)?.closest('label');
            const actions = form.querySelector('.form-actions');
            const accountTabs = document.createElement('div');
            accountTabs.className = 'account-tabs';
            accountTabs.setAttribute('role', 'tablist');
            accountTabs.setAttribute('aria-label', 'Account sections');
            const accountPanels = document.createElement('div');
            accountPanels.className = 'account-tab-panels';
            const accountGroups = [
                {
                    id: 'personal',
                    label: 'Personal Information',
                    nodes: [
                        profile,
                        labelFor('full_name'),
                        labelFor('first_name'),
                        labelFor('middle_name'),
                        labelFor('last_name'),
                        labelFor('date_of_birth'),
                        labelFor('contact_number'),
                        labelFor('email_address'),
                        labelFor('physical_address'),
                        labelFor('emergency_contact_name'),
                        labelFor('emergency_contact_relationship'),
                        labelFor('emergency_contact_number'),
                        labelFor('profile_picture'),
                        labelFor('remove_profile_picture')
                    ]
                }
            ];
            if (employeeDetails) accountGroups.push({id: 'employment', label: 'Employment Information', nodes: [employeeDetails]});
            accountGroups.push({
                id: 'security',
                label: 'Account Security',
                nodes: [labelFor('username'), labelFor('password'), labelFor('confirm_password'), form.querySelector('.account-password-help'), accountDetails]
            });
            const tabRecords = [];
            accountGroups.forEach(group => {
                const tab = document.createElement('button');
                tab.type = 'button';
                tab.className = 'page-tab';
                tab.id = `smarttrack-account-tab-${group.id}`;
                tab.setAttribute('role', 'tab');
                tab.setAttribute('aria-controls', `smarttrack-account-panel-${group.id}`);
                tab.setAttribute('aria-selected', String(group.id === 'personal'));
                tab.tabIndex = group.id === 'personal' ? 0 : -1;
                tab.textContent = group.label;
                const panel = document.createElement('section');
                panel.className = 'account-tab-panel';
                panel.id = `smarttrack-account-panel-${group.id}`;
                panel.setAttribute('role', 'tabpanel');
                panel.setAttribute('aria-labelledby', tab.id);
                panel.tabIndex = 0;
                panel.hidden = group.id !== 'personal';
                group.nodes.filter(Boolean).forEach(node => panel.append(node));
                accountTabs.append(tab);
                accountPanels.append(panel);
                tabRecords.push({tab, panel});
                tab.addEventListener('click', () => activateTab(tabRecords, tab));
                tab.addEventListener('keydown', event => {
                    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                    event.preventDefault();
                    const tabs = tabRecords.map(record => record.tab);
                    const current = tabs.indexOf(tab);
                    const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                        : (current + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                    tabs[next].focus();
                    activateTab(tabRecords, tabs[next]);
                });
            });
            form.append(accountTabs, accountPanels);
            if (actions) form.append(actions);
            const normalizeAccountPanelHeight = () => {
                let tallestPanel = 0;
                tabRecords.forEach(({tab, panel}) => {
                    panel.hidden = false;
                    tallestPanel = Math.max(tallestPanel, panel.getBoundingClientRect().height);
                    panel.hidden = tab.getAttribute('aria-selected') !== 'true';
                });
                accountPanels.style.minHeight = `${Math.ceil(tallestPanel)}px`;
            };
            normalizeAccountPanelHeight();
            window.addEventListener('resize', normalizeAccountPanelHeight, {passive: true});
        }
    }
})();
