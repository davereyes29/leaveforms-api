<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Portal authentication (shared with legacy leaveforms)
    |--------------------------------------------------------------------------
    |
    | The KDT portal sets a cookie (default: userID) containing a hash that maps
    | to kdtphdb.kdtlogin.fldUserHash. This API reads that cookie — it does not
    | issue its own login tokens.
    |
    */
    'portal_cookie_name' => env('PORTAL_COOKIE_NAME', 'userID'),

    'portal_login_url' => env('PORTAL_LOGIN_URL', 'http://localhost/KDTPortalLogin'),

    /*
    |--------------------------------------------------------------------------
    | Approver fallback
    |--------------------------------------------------------------------------
    |
    | When no formspic row matches the filer's primary group, route to President.
    | Set LEAVE_PRESIDENT_EMP_ID to the employee_list id used in production.
    |
    */
    'president_emp_id' => env('LEAVE_PRESIDENT_EMP_ID'),

    /*
    |--------------------------------------------------------------------------
    | Admin reviewer (VL → SL / VL → EL conversion, Sick Leave, PTB, EL, LL, ML, PL, SPL)
    |--------------------------------------------------------------------------
    |
    | employee_list.id of the HR/admin account that reviews conversions
    | and admin-approved leave requests (SL, PTB, EL, LL, ML, PL, SPL).
    |
    */
    'admin_emp_id' => env('LEAVE_ADMIN_EMP_ID'),

    /*
    |--------------------------------------------------------------------------
    | All-employee monthly attendance report
    |--------------------------------------------------------------------------
    |
    | kdtphdb.p_permissions.permission_id. An employee with this row in
    | user_permissions can open the monthly attendance report for every
    | active employee. Empty disables the grant. Default 59 is
    | "All Employee Monthly Report" on the Leave Form module.
    |
    */
    'all_employee_monthly_report_permission_id' => (static function (): ?int {
        $raw = env('LEAVE_ALL_EMPLOYEE_MONTHLY_REPORT_PERMISSION_ID', '59');

        if ($raw === null || $raw === '') {
            return null;
        }

        $raw = trim((string) $raw);

        if ($raw === '' || ! ctype_digit($raw) || (int) $raw < 1) {
            return null;
        }

        return (int) $raw;
    })(),

    /*
    |--------------------------------------------------------------------------
    | Quarterly VL exceeded memo
    |--------------------------------------------------------------------------
    |
    | kdtphdb.p_permissions.permission_id. Active employees with this
    | user_permissions row are added to the To line of the quarterly VL
    | limit reminder, together with LEAVE_ADMIN_EMP_ID. Empty disables
    | the extra recipients. Default 60 is "VL Exceed Recipient".
    |
    */
    'quarterly_vl_exceeded_permission_id' => (static function (): ?int {
        $raw = env('LEAVE_QUARTERLY_VL_EXCEEDED_PERMISSION_ID', '60');

        if ($raw === null || $raw === '') {
            return null;
        }

        $raw = trim((string) $raw);

        if ($raw === '' || ! ctype_digit($raw) || (int) $raw < 1) {
            return null;
        }

        return (int) $raw;
    })(),

    /*
    |--------------------------------------------------------------------------
    | Primary-group overrides (leaveforms only)
    |--------------------------------------------------------------------------
    |
    | kdtphdb_new.employee_list.group_id is read-only. Use this when an
    | employee's stored group is a dummy (e.g. Ship) but leave routing must
    | treat them as another group (e.g. Systems).
    |
    | Format: emp_id:group_id,emp_id:group_id
    | Example: 212:16
    |
    */
    'employee_group_overrides' => (static function (): array {
        $raw = trim((string) env('LEAVE_EMPLOYEE_GROUP_OVERRIDES', ''));

        if ($raw === '') {
            return [];
        }

        $map = [];

        foreach (preg_split('/\s*,\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $pair) {
            if (! str_contains($pair, ':')) {
                continue;
            }

            [$empId, $groupId] = array_map('trim', explode(':', $pair, 2));

            if (! ctype_digit($empId) || ! ctype_digit($groupId) || (int) $empId < 1 || (int) $groupId < 1) {
                continue;
            }

            $map[(int) $empId] = (int) $groupId;
        }

        return $map;
    })(),

    /*
    |--------------------------------------------------------------------------
    | React frontend (separate repo)
    |--------------------------------------------------------------------------
    |
    | Used for CORS so the browser can send the portal cookie with API requests.
    | Your coworker's dev server is typically http://localhost:5173 (Vite).
    |
    */
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | Leave attachments
    |--------------------------------------------------------------------------
    */
    'attachments' => [
        'disk' => env('LEAVE_ATTACHMENT_DISK', 'local'),
        'max_kb' => (int) env('LEAVE_ATTACHMENT_MAX_KB', 10240),
        'max_files' => (int) env('LEAVE_ATTACHMENT_MAX_FILES', 5),
        'min_files' => 1,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy leaveforms Uploads (for leave:migrate-legacy)
    |--------------------------------------------------------------------------
    |
    | V1 stores files at: {uploads_path}/{emp_id}/{start_date}/{l_attachment}
    | e.g. C:\xampp\htdocs\forms\Uploads\209\2022-12-12\medcert.pdf
    |
    */
    'legacy' => [
        'uploads_path' => env('LEGACY_UPLOADS_PATH', 'C:\\xampp\\htdocs\\forms\\Uploads'),

        /*
        | Credit-sheet cutoff used by leave:migrate-legacy. Load the sheet first.
        | Pending leaves that start before this day are imported as rejected and
        | do not reserve credits. Confirmed VL/SL that start on or after this day
        | deduct paid days from that sheet balance. Earlier confirmed leaves stay
        | as history and do not move credits. Set the next cutoff here (for
        | example 2026-10-16) before re-running the migrate. Empty disables both.
        |
        */
        'pending_reject_before' => env('LEAVE_LEGACY_PENDING_REJECT_BEFORE', '2026-10-16'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email notifications
    |--------------------------------------------------------------------------
    */
    'notifications' => [
        'enabled' => env('LEAVE_NOTIFICATIONS_ENABLED', true),

        /*
        | Temporary "FOR DEMO" label in the leave email header (right of brand).
        | Set LEAVE_MAIL_DEMO_LABEL=false to remove.
        */
        'demo_label' => env('LEAVE_MAIL_DEMO_LABEL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin approval reminders
    |--------------------------------------------------------------------------
    |
    | Bulk is once per Asia/Manila calendar day and does not lock singles.
    | Single is once per (leave, approver) per Manila day and does not lock bulk.
    |
    */
    'reminders' => [
        'timezone' => 'Asia/Manila',
    ],

    /*
    |--------------------------------------------------------------------------
    | Employment status (admin balance table)
    |--------------------------------------------------------------------------
    |
    | kdtphdb_new.designation_list has no employment-type column. Map
    | emp_prof.fldDesig → designation_list (KDTP always id 29), falling
    | back to employee_list.designation when fldDesig is missing or unknown.
    | Regular is everyone whose resolved designation is not in the lists below.
    |
    */
    'employment' => [
        'probationary_designation_ids' => [8, 20, 54],
        'contractual_designation_ids' => [9, 49, 51, 53],
    ],

    /*
    |--------------------------------------------------------------------------
    | Annual VL / SL entitlement (admin distribution)
    |--------------------------------------------------------------------------
    |
    | Tenure is complete years from employee_list.date_hired to 1 January of
    | the grant year (Asia/Manila). SL is 15 under the threshold, 18 at or over.
    |
    */
    'annual_entitlement' => [
        'tenure_years' => 3,
        'vl' => '15.00',
        'sl_under' => '15.00',
        'sl_at_or_over' => '18.00',
    ],

    /*
    |--------------------------------------------------------------------------
    | Newly regularized entitlement (admin distribution)
    |--------------------------------------------------------------------------
    |
    | Mid-year catch-up for employees who missed the Jan 1 annual grant.
    | Tenure is measured as of today (Asia/Manila). Regularization date is
    | date_hired + 6 months. VL/SL = remaining inclusive calendar months
    | through December × rate. PTB is a flat one-time grant. EL is granted
    | at hiring via POST /admin/balances, not on this screen.
    |
    */
    'regularization_entitlement' => [
        'min_months' => 6,
        'max_months' => 12,
        'monthly_rate' => '1.25',
        'ptb' => '180.00',
    ],

    /*
    |--------------------------------------------------------------------------
    | Contractual entitlement (admin distribution)
    |--------------------------------------------------------------------------
    |
    | Admin types VL and/or SL amounts per contractual employee (positive,
    | at most max_per_type). Ledger remarks are a fixed server string.
    |
    */
    'contractual_entitlement' => [
        'max_per_type' => '15.00',
        'remarks' => 'Contractual leave credits',
    ],

    /*
    |--------------------------------------------------------------------------
    | Vacation Leave (VL) advance notice
    |--------------------------------------------------------------------------
    |
    | Self-file only. File Leave for Members (on-behalf) skips this gate.
    | Duration below notice_threshold_days is not gated (same-day / late VL).
    | Duration from notice_threshold_days up to but not including
    | long_notice_threshold_days → start ≥ today +
    | three_day_notice_calendar_days calendar days (Asia/Manila).
    | Duration at or above long_notice_threshold_days → start ≥ today +
    | long_notice_calendar_days calendar days.
    |
    | Quarterly VL cap is informational (never 422). Confirmed + pending_conversion
    | VL workdays overlapping the quarter count. Converted-to-SL/EL do not.
    | Projected == cap → employee warning only. Projected > cap → warning.
    | On approval, compare the quarter total before and after this leave.
    | Reaching a new whole day of 10 or more sends a memo. A total still
    | over 9 that reached no such day (9.5, 10.5, 11.5) sends a warning.
    | To: admin plus VL Exceed Recipient holders. Cc: designated VL approvers.
    |
    */
    'vacation_leave' => [
        'notice_threshold_days' => '3.00',
        'three_day_notice_calendar_days' => 7,
        'long_notice_threshold_days' => '4.00',
        'long_notice_calendar_days' => 30,
        'quarterly_cap_days' => '9.00',
    ],

    /*
    |--------------------------------------------------------------------------
    | Long Leave (LL)
    |--------------------------------------------------------------------------
    |
    | Unpaid. Duration is inclusive calendar days, bounded by calendar months.
    | Requires 1–5 supporting documents on submit. Dates cannot overlap other
    | active leave. Another pending LL also blocks a new file.
    |
    */
    'long_leave' => [
        'min_months' => 1,
        'max_months' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Maternity / Paternity Leave
    |--------------------------------------------------------------------------
    |
    | Credits are granted when the request is filed (not at annual /
    | regularization). ML is exactly 105 inclusive calendar days.
    | PL is exactly 7 workdays, at most 4 confirmed takes per employee,
    | and requires 1–5 Paternity Notification Form files.
    |
    */
    'parental_leave' => [
        'ml_days' => 105,
        'pl_workdays' => 7,
        'pl_max_confirmed' => 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | Special Leave (SPL)
    |--------------------------------------------------------------------------
    |
    | Paid, event-specific, non-cumulative. No rolling credits, no carry,
    | no cash conversion. Duration is 1 day through the reason-matrix maximum.
    | Philippines-based / short-term overseas: working days.
    | Long-term overseas qualifying deaths: 21 calendar days + 2 travel
    | days (23 inclusive calendar days). Marriage stays working days.
    |
    */
    'special_leave' => [
        'ltd_death_calendar_days' => 23,
    ],

    /*
    |--------------------------------------------------------------------------
    | Leave monetization candidates (admin report)
    |--------------------------------------------------------------------------
    |
    | Excess VL / SL above the retained floors may be converted to cash.
    | Balances are as of min(today, Nov 30 of conversion year) Asia/Manila:
    | on or before the cut-off day use live available; after it, ledger
    | available_after as of end of that cut-off day.
    |
    */
    'monetization' => [
        'vl_retain' => '10.00',
        'sl_retain' => '30.00',
        'balance_cut_off_month' => 11,
        'balance_cut_off_day' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Daily report (default values)
    |--------------------------------------------------------------------------
    |
    | Default values for daily report.
    |
    */
    'daily_report' => [
        'location_id' => 1,
        'mh_type' => 2,
        'tow' => [
            'half_am' => 10,
            'half_pm' => 11,
            'full' => 12,
        ],
        'duration_minutes' => [
            'half_am' => 240,
            'half_pm' => 240,
            'full' => 480,
        ],
        /*
         * webjmrdb.itemofworkstable name when it does not match leave_type.type.
         * Other codes use leave_type.type (Vacation Leave, Sick Leave, ...).
         */
        'item_names' => [
            'PTB' => 'Tubercolosis Leave',
        ],
    ],

];
