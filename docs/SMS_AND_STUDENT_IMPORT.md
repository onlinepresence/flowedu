# SMS (mNotify) and bulk student import

## SMS

- **Credentials:** Admin → System Settings → SMS & Notifications. The API key is
  stored encrypted in the `settings` table (`sms.api_key`); there is deliberately
  no `.env` fallback. Sender ID, optional base URL, master switch and event
  toggles live in the same table.
- **Balance:** read-only call to mNotify, cached for ~60s. The app never writes to
  the mNotify wallet.
- **Events:** registry in [`config/sms.php`](../config/sms.php), grouped by module.
  All events are off by default. Broadcast events (results, announcements,
  evaluations) only target active students: approved, not graduated/rejected,
  activated, active account, not currently suspended (open disciplinary record).
- **Audience cap:** `Student::scopeCommunicationActive()` is the single place to
  adjust who counts as an active student.
- **Caps:** global `sms.daily_cap` and per-event `sms.event.<key>.cap`, counted in
  credits (segments). `0` means unlimited. When a cap is reached, sends are
  skipped until the next day. Counters are cached per day and re-seeded from the
  log if the cache is cleared.
- **Credits:** one credit = one segment (160 GSM-7 chars, 153 when multipart;
  70/67 for UCS-2). Default templates aim at one credit. Overrides that run
  longer cost more; the UI shows the segment count.
- **Batching:** broadcast messages send many recipients per request
  (`sms.batch_size`, provider max 1000). Personalised messages are one request
  each. Both run on the queue with the `sms-send` rate limiter.
- **Errors:** recipients see nothing; the main action never fails because of SMS.
  Admins see mapped messages in the SMS page/test send; raw provider payloads go
  to the log (key redacted).
- **Log:** `sms_messages` is metadata only (event, masked recipient/count,
  status, provider code, segments, credits, date). Never the message body. It is
  pruned by `sms:prune` (scheduled daily) using `sms.log_retention_days`
  (default 30), which also removes stale credentials CSV files.

## Bulk student import

- Entry point: Students → Import Students (`admin.students.import`).
- Template: XLSX with `students` (columns + example) and `reference` (program and
  hall **names**) sheets.
- Required columns: `index_number, lastname, firstname, phone_number, gender,
  date_of_birth, program, hall, level`. Optional: `othernames, email`.
  Program/hall are matched by name; level is 100–400.
- Parsed rows are stored on the private disk (token in the component) so there is
  no row cap and the Livewire payload stays small. Every row is shown for review;
  rows can be excluded; per-row errors are collapsed.
- The import button is disabled when `current active students + ready rows`
  exceeds the licence band (`max_active_students`).
- Each row creates a `users` row (`username = index_number`, generated password,
  `must_change_password = true`, nullable email) and an approved student with
  `imported_at` set, `is_new = true`. Notifications are queued: email when the
  row has an address, SMS when configured and enabled. A one-time credentials CSV
  is available to the importing admin.
- Onboarding: login → forced password change → personal/guardian steps → review
  page. The review page confirms details and activates. Imported students skip
  index-number reassignment (their index is already official).
- Deletion: imported students can never delete their account; self-registered
  students may only while unapproved.

## Registration modes

Both `School.is_admit` (admissions open) and
`system_preferences.allow_student_self_registration` gate the public register
button; admins manage both in System Preferences. Admin imports are unaffected.
