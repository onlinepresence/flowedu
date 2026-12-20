<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Students;

use App\Jobs\SendStudentImportEmailJob;
use App\Livewire\Concerns\DispatchesCollegeToasts;
use App\Models\User;
use App\Services\SchoolLicenceService;
use App\Services\Sms\SmsNotifier;
use App\Services\Sms\SmsRecipients;
use App\Services\Sms\SmsSettings;
use App\Services\StudentLicenceCapService;
use App\Services\Students\StudentSpreadsheetImportService;
use App\Support\FilepondPendingFile;
use App\Support\MailSetup;
use App\Support\SmsSetup;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Upload -> review -> import -> result for bulk student creation.
 *
 * Parsed rows are kept in a JSON file on the private disk (token in the
 * component) so the Livewire payload stays small with no row cap.
 */
class StudentImportPage extends Component
{
    use DispatchesCollegeToasts;

    public string $importPath = '';

    public bool $sendEmail = false;

    public bool $sendSms = false;

    public string $token = '';

    public int $page = 1;

    public int $perPage = 25;

    /** @var array<string, bool> */
    public array $excluded = [];

    /**
     * @var array{total: int, ready: int, errors: int, emails: int, sms: int, segments: int, credits: int}
     */
    public array $summary = ['total' => 0, 'ready' => 0, 'errors' => 0, 'emails' => 0, 'sms' => 0, 'segments' => 1, 'credits' => 0];

    public bool $capBlocked = false;

    public string $capMessage = '';

    public bool $imported = false;

    public int $created = 0;

    public int $skipped = 0;

    /** @var list<string> */
    public array $importErrors = [];

    public int $errorOverflow = 0;

    public string $credentialsToken = '';

    public bool $mailAvailable = false;

    public bool $smsAvailable = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAdminPermission('nav_students_index'), 403);

        $this->mailAvailable = MailSetup::isConfigured();
        $this->smsAvailable = SmsSetup::isAvailable()
            && app(SmsSettings::class)->eventEnabled('import_credentials');
        $this->sendEmail = $this->mailAvailable;
        $this->sendSms = $this->smsAvailable;
    }

    public function parse(StudentSpreadsheetImportService $service): void
    {
        $this->validate(['importPath' => ['required', 'string', 'max:500']]);

        $userId = (int) auth()->id();
        if (! FilepondPendingFile::assertOwnedPendingPath($this->importPath, $userId)) {
            $this->addError('importPath', __('Invalid upload.'));

            return;
        }

        $absolute = Storage::disk('local')->path($this->importPath);
        if (! is_readable($absolute)) {
            $this->addError('importPath', __('Uploaded file is no longer available. Upload again.'));

            return;
        }

        $parsed = $service->parse($absolute);
        if ($parsed['errors'] !== []) {
            $this->addError('importPath', $parsed['errors'][0]);

            return;
        }

        if ($parsed['rows'] === []) {
            $this->addError('importPath', __('The file has no student rows.'));

            return;
        }

        $token = (string) Str::ulid();
        Storage::disk('local')->put(
            $this->reviewPath($token),
            (string) json_encode($parsed['rows'], JSON_UNESCAPED_UNICODE)
        );

        $this->token = $token;
        $this->page = 1;
        $this->excluded = [];
        $this->imported = false;
        $this->importErrors = [];
        $this->created = 0;
        $this->skipped = 0;
        $this->credentialsToken = '';

        $this->rebuildSummary();

        $this->importPath = '';
        $this->dispatch('clear-filepond');
        $this->collegeToast(__('File parsed. Review the rows before importing.'));
    }

    public function toggleExclude(int $excelRow): void
    {
        $key = (string) $excelRow;
        if (isset($this->excluded[$key])) {
            unset($this->excluded[$key]);
        } else {
            $this->excluded[$key] = true;
        }

        $this->rebuildSummary();
    }

    public function updatedSendSms(): void
    {
        $this->rebuildSummary();
    }

    public function previousPage(): void
    {
        $this->page = max(1, $this->page - 1);
    }

    public function nextPage(int $totalPages): void
    {
        $this->page = min(max(1, $totalPages), $this->page + 1);
    }

    public function import(StudentSpreadsheetImportService $service): void
    {
        if ($this->token === '' || $this->imported) {
            return;
        }

        $this->rebuildSummary();
        if ($this->capBlocked) {
            $this->addError('import', $this->capMessage);

            return;
        }

        $rows = $this->loadRows();
        $credentials = [];
        $errors = [];
        $created = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            if (($row['errors'] ?? []) !== [] || $this->isExcluded((int) ($row['excel_row'] ?? 0))) {
                $skipped++;

                continue;
            }

            $result = $service->importRow($row);
            if (! $result['ok'] || $result['user_id'] === null) {
                $errors = array_merge($errors, $result['errors']);
                $skipped++;

                continue;
            }

            $created++;
            $user = User::query()->with('student')->find($result['user_id']);
            $credentials[] = [
                'index' => (string) $user?->username,
                'name' => (string) $user?->name,
                'email' => (string) ($user?->email ?? ''),
                'phone' => (string) ($user?->student?->phone_number ?? ''),
                'password' => (string) $result['password'],
            ];

            if ($user !== null && ($this->sendEmail || $this->sendSms)) {
                SendStudentImportEmailJob::dispatch(
                    (int) $user->id,
                    (string) $result['password'],
                    route('login'),
                    $this->sendEmail && $this->mailAvailable,
                    $this->sendSms,
                );
            }
        }

        $this->created = $created;
        $this->skipped = $skipped;
        $this->importErrors = array_slice($errors, 0, 100);
        $this->errorOverflow = max(0, count($errors) - count($this->importErrors));
        $this->imported = true;

        if ($credentials !== []) {
            $this->credentialsToken = $this->writeCredentialsCsv($credentials);
        }

        $this->collegeToast(__('Import finished: :created created, :skipped skipped.', [
            'created' => $created,
            'skipped' => $skipped,
        ]));
    }

    public function cancelReview(): void
    {
        $this->deleteReviewFile();
        $this->reset(['token', 'excluded', 'imported', 'created', 'skipped', 'importErrors', 'errorOverflow', 'credentialsToken']);
        $this->page = 1;
        $this->summary = ['total' => 0, 'ready' => 0, 'errors' => 0, 'emails' => 0, 'sms' => 0, 'segments' => 1, 'credits' => 0];
        $this->capBlocked = false;
        $this->capMessage = '';
    }

    public function render(): View
    {
        $rows = $this->token !== '' ? $this->loadRows() : [];
        $total = count($rows);
        $totalPages = max(1, (int) ceil($total / $this->perPage));
        $page = min(max(1, $this->page), $totalPages);

        return view('livewire.admin.students.student-import-page', [
            'pageRows' => array_slice($rows, ($page - 1) * $this->perPage, $this->perPage),
            'totalRows' => $total,
            'totalPages' => $totalPages,
            'currentPage' => $page,
        ])->layout('components.layouts.admin', [
            'title' => __('Import Students'),
            'headerTitle' => __('Import Students'),
            'headerDescription' => __('Upload a spreadsheet, review every row, then create the accounts.'),
        ]);
    }

    private function rebuildSummary(): void
    {
        $rows = $this->loadRows();
        $ready = 0;
        $errors = 0;
        $emails = 0;
        $sms = 0;

        foreach ($rows as $row) {
            if (($row['errors'] ?? []) !== []) {
                $errors++;

                continue;
            }

            if ($this->isExcluded((int) ($row['excel_row'] ?? 0))) {
                continue;
            }

            $ready++;
            if (trim((string) ($row['data']['email'] ?? '')) !== '') {
                $emails++;
            }
            if (SmsRecipients::normalize((string) ($row['data']['phone_number'] ?? '')) !== null) {
                $sms++;
            }
        }

        $estimate = app(SmsNotifier::class)->estimate('import_credentials', [
            'username' => '0123456789',
            'password' => 'AbcdEfghij',
            'url' => route('login'),
            'name' => 'Kwame Mensah',
        ], $sms);

        $this->summary = [
            'total' => count($rows),
            'ready' => $ready,
            'errors' => $errors,
            'emails' => $emails,
            'sms' => $sms,
            'segments' => $estimate['segments'],
            'credits' => $estimate['credits'],
        ];

        $this->evaluateCap($ready);
    }

    private function evaluateCap(int $ready): void
    {
        $this->capBlocked = false;
        $this->capMessage = '';

        $max = app(SchoolLicenceService::class)->maxActiveStudents();
        if ($max === null || $max <= 0) {
            return;
        }

        $active = app(StudentLicenceCapService::class)->activeStudentsCount();
        if ($active + $ready > $max) {
            $this->capBlocked = true;
            $this->capMessage = __('This import would exceed your licence band: :active active students + :incoming incoming, but the licence allows :max. Reduce the rows or upgrade.', [
                'active' => $active,
                'incoming' => $ready,
                'max' => $max,
            ]);
        }
    }

    private function isExcluded(int $excelRow): bool
    {
        return isset($this->excluded[(string) $excelRow]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadRows(): array
    {
        if ($this->token === '') {
            return [];
        }

        $disk = Storage::disk('local');
        $path = $this->reviewPath($this->token);
        if (! $disk->exists($path)) {
            return [];
        }

        $rows = json_decode((string) $disk->get($path), true);

        return is_array($rows) ? array_values($rows) : [];
    }

    private function reviewPath(string $token): string
    {
        return 'student-imports/'.auth()->id().'/'.$token.'.json';
    }

    private function deleteReviewFile(): void
    {
        if ($this->token !== '') {
            Storage::disk('local')->delete($this->reviewPath($this->token));
        }
    }

    /**
     * @param  list<array<string, string>>  $credentials
     */
    private function writeCredentialsCsv(array $credentials): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['index_number', 'name', 'email', 'phone', 'temporary_password']);
        foreach ($credentials as $row) {
            fputcsv($handle, [$row['index'], $row['name'], $row['email'], $row['phone'], $row['password']]);
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        $token = (string) Str::ulid();
        Storage::disk('local')->put('student-credentials/'.auth()->id().'/'.$token.'.csv', $csv);

        return $token;
    }
}
