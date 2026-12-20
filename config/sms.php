<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SMS provider defaults and the event registry
|--------------------------------------------------------------------------
|
| Credentials are NOT read from here: the API key and sender ID live in the
| settings table (encrypted at rest), configured from the admin UI. This file
| only holds provider defaults, batching/rate-limit knobs and the registry of
| events the school may enable, with their default one-credit templates.
|
*/

return [

    'base_url' => 'https://api.mnotify.com/api',

    'connect_timeout' => 5,
    'timeout' => 10,

    // Balance is read-only and cached briefly so a page refresh never hammers
    // the provider.
    'balance_cache_seconds' => 60,

    // mNotify accepts many recipients per request; broadcasts are chunked.
    'batch_size' => 500,
    'max_recipients_per_request' => 1000,

    // Per-request limits (a broadcast chunk is one request, not N).
    'rate_limits' => [
        'sms-send' => 30,
    ],

    // How long a generated credentials CSV stays downloadable.
    'credentials_retention_hours' => 24,

    /*
    | Event registry. audience: direct (a specific recipient) or broadcast
    | (active students only). Templates target <= 160 GSM-7 characters so a
    | default message costs one credit. Placeholders:
    | {school} {name} {username} {password} {url} {status}
    */
    'events' => [

        // Admissions
        'admission_approved' => [
            'label' => 'Admission approved',
            'group' => 'Admissions',
            'audience' => 'direct',
            'template' => '{school}: Your admission has been approved. Login at {url} with your index number.',
        ],
        'admission_rejected' => [
            'label' => 'Admission rejected',
            'group' => 'Admissions',
            'audience' => 'direct',
            'template' => '{school}: Your admission application was not successful. Check your email for details.',
        ],
        'application_received' => [
            'label' => 'Application received',
            'group' => 'Admissions',
            'audience' => 'direct',
            'template' => '{school}: We received your admission application. You will be notified after review.',
        ],

        // Student accounts
        'import_credentials' => [
            'label' => 'Imported student credentials',
            'group' => 'Student Accounts',
            'audience' => 'direct',
            'template' => '{school}: Portal ready. User: {username} Pass: {password} Login: {url}. Change your password after login.',
        ],
        'password_reset' => [
            'label' => 'Password reset by admin',
            'group' => 'Student Accounts',
            'audience' => 'direct',
            'template' => '{school}: Your password was reset by an administrator. Login at {url} and change it immediately.',
        ],
        'account_status' => [
            'label' => 'Account locked / unlocked',
            'group' => 'Student Accounts',
            'audience' => 'direct',
            'template' => '{school}: Your account has been {status}. Contact the administration if you need help.',
        ],

        // Finance
        'fee_breakdown_requested' => [
            'label' => 'Fee breakdown requested',
            'group' => 'Finance',
            'audience' => 'direct',
            'template' => '{school}: {name} requested a fee breakdown. Review it in the finance dashboard.',
        ],
        'fee_breakdown_ready' => [
            'label' => 'Fee breakdown ready',
            'group' => 'Finance',
            'audience' => 'direct',
            'template' => '{school}: Your fee breakdown is ready. Login at {url} to view it.',
        ],
        'invoice_issued' => [
            'label' => 'Invoice issued',
            'group' => 'Finance',
            'audience' => 'direct',
            'template' => '{school}: A new invoice has been issued to you. Login at {url} to view it.',
        ],
        'payment_recorded' => [
            'label' => 'Payment recorded',
            'group' => 'Finance',
            'audience' => 'direct',
            'template' => '{school}: Your payment has been recorded. Login at {url} to view your receipt.',
        ],
        'scholarship_awarded' => [
            'label' => 'Scholarship awarded',
            'group' => 'Finance',
            'audience' => 'direct',
            'template' => '{school}: You have been awarded a scholarship. Login at {url} for details.',
        ],

        // Staff
        'leave_submitted' => [
            'label' => 'Leave submitted (approvers)',
            'group' => 'Staff',
            'audience' => 'direct',
            'template' => '{school}: A staff leave request needs your review.',
        ],
        'leave_decision' => [
            'label' => 'Leave approved / rejected',
            'group' => 'Staff',
            'audience' => 'direct',
            'template' => '{school}: Your leave request was {status}. Login at {url} for details.',
        ],

        // Memos
        'memo_routed' => [
            'label' => 'Memo routed / needs action',
            'group' => 'Memos',
            'audience' => 'direct',
            'template' => '{school}: A memo needs your attention. Login at {url}.',
        ],
        'memo_signed' => [
            'label' => 'Memo signed / returned',
            'group' => 'Memos',
            'audience' => 'direct',
            'template' => '{school}: Your memo was {status}. Login at {url}.',
        ],

        // Academic
        'results_published' => [
            'label' => 'Results published',
            'group' => 'Academic',
            'audience' => 'broadcast',
            'template' => '{school}: Your results have been published. Login at {url} to view them.',
        ],
        'transcript_ready' => [
            'label' => 'Transcript ready',
            'group' => 'Academic',
            'audience' => 'direct',
            'template' => '{school}: Your transcript request is ready. Login at {url}.',
        ],
        'evaluation_published' => [
            'label' => 'Evaluation published',
            'group' => 'Academic',
            'audience' => 'broadcast',
            'template' => '{school}: A new evaluation is open. Login at {url} to participate.',
        ],

        // Welfare
        'clearance_completed' => [
            'label' => 'Clearance completed',
            'group' => 'Welfare',
            'audience' => 'direct',
            'template' => '{school}: Your clearance has been completed. Login at {url}.',
        ],
        'graduation_approved' => [
            'label' => 'Graduation approved',
            'group' => 'Welfare',
            'audience' => 'direct',
            'template' => '{school}: Your graduation has been approved. Login at {url}.',
        ],
        'disciplinary_record' => [
            'label' => 'Disciplinary record filed',
            'group' => 'Welfare',
            'audience' => 'direct',
            'template' => '{school}: A disciplinary record was filed on your account. Contact the student affairs office.',
        ],

        // Announcements
        'announcement_published' => [
            'label' => 'Announcement published',
            'group' => 'Announcements',
            'audience' => 'broadcast',
            'template' => '{school}: A new announcement was published. Login at {url} to read it.',
        ],
    ],
];
