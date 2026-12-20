<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\Models\Hall;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Rules\GhanaMobilePhone;
use App\Services\SpreadsheetImportService;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Parses and validates a student import spreadsheet (no row cap), then
 * creates user + student rows one transaction at a time.
 */
final class StudentSpreadsheetImportService
{
    public const REQUIRED_COLUMNS = [
        'index_number',
        'lastname',
        'firstname',
        'phone_number',
        'gender',
        'date_of_birth',
        'program',
        'hall',
        'level',
    ];

    public const OPTIONAL_COLUMNS = [
        'othernames',
        'email',
    ];

    public function __construct(private readonly SpreadsheetImportService $spreadsheet) {}

    /**
     * @return array{errors: list<string>, rows: list<array<string, mixed>>}
     */
    public function parse(string $absolutePath, int $maxRows = 10000): array
    {
        $raw = $this->spreadsheet->readFirstSheetRowsFromPath($absolutePath, $maxRows);

        if ($raw === []) {
            return ['errors' => [__('Could not read spreadsheet or file is empty.')], 'rows' => []];
        }

        $header = array_map(fn ($h): string => $this->normalizeHeader($h), $raw[0] ?? []);
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $header));
        if ($missing !== []) {
            return [
                'errors' => [__('Missing required columns: :cols.', ['cols' => implode(', ', $missing)])],
                'rows' => [],
            ];
        }

        $indexes = [];
        foreach (array_merge(self::REQUIRED_COLUMNS, self::OPTIONAL_COLUMNS) as $column) {
            $indexes[$column] = array_search($column, $header, true);
        }

        $programs = Program::query()->get(['id', 'name', 'department_id']);
        $halls = Hall::query()->get(['id', 'name']);

        $seenIndex = [];
        $seenPhone = [];
        $seenEmail = [];
        $rows = [];

        foreach (array_slice($raw, 1) as $offset => $line) {
            $excelRow = $offset + 2;
            $cell = function (string $column) use ($indexes, $line): string {
                $i = $indexes[$column] ?? null;
                if ($i === null || $i === false) {
                    return '';
                }
                $value = $line[$i] ?? '';

                return is_scalar($value) ? trim((string) $value) : '';
            };

            $data = [
                'index_number' => $cell('index_number'),
                'lastname' => $cell('lastname'),
                'firstname' => $cell('firstname'),
                'othernames' => $cell('othernames'),
                'email' => mb_strtolower($cell('email')),
                'phone_number' => $cell('phone_number'),
                'gender' => mb_strtolower($cell('gender')),
                'date_of_birth' => $cell('date_of_birth'),
                'program' => $cell('program'),
                'hall' => $cell('hall'),
                'level' => $cell('level'),
            ];

            if (implode('', $data) === '') {
                continue;
            }

            $errors = [];

            $validator = Validator::make($data, [
                'phone_number' => ['required', 'string', new GhanaMobilePhone, 'unique:students,phone_number'],
                'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
                'date_of_birth' => ['required', 'date', 'before_or_equal:today'],
                'gender' => ['required', 'in:male,female'],
                'level' => ['required', 'in:100,200,300,400'],
            ]);

            foreach ($validator->errors()->all() as $message) {
                $errors[] = __('Row :row: :message', ['row' => $excelRow, 'message' => $message]);
            }

            $index = $data['index_number'];
            if ($index === '') {
                $errors[] = __('Row :row: index number is required.', ['row' => $excelRow]);
            } elseif (mb_strlen($index) > 64) {
                $errors[] = __('Row :row: index number is too long.', ['row' => $excelRow]);
            } elseif (isset($seenIndex[$index])) {
                $errors[] = __('Row :row: index number is duplicated in this file.', ['row' => $excelRow]);
            } elseif (Student::query()->where('index_number', $index)->exists() || User::query()->where('username', $index)->exists()) {
                $errors[] = __('Row :row: index number already exists.', ['row' => $excelRow]);
            } else {
                $seenIndex[$index] = true;
            }

            $phone = PhoneNumber::ghana($data['phone_number']);
            if ($phone !== null) {
                if (isset($seenPhone[$phone])) {
                    $errors[] = __('Row :row: phone number is duplicated in this file.', ['row' => $excelRow]);
                }
                $seenPhone[$phone] = true;
            }

            if ($data['email'] !== '') {
                if (isset($seenEmail[$data['email']])) {
                    $errors[] = __('Row :row: email is duplicated in this file.', ['row' => $excelRow]);
                }
                $seenEmail[$data['email']] = true;
            }

            $program = $this->resolveProgram($programs, $data['program']);
            if ($program === 'missing') {
                $errors[] = __('Row :row: program not found: :name.', ['row' => $excelRow, 'name' => $data['program']]);
            } elseif ($program === 'ambiguous') {
                $errors[] = __('Row :row: program name is ambiguous: :name.', ['row' => $excelRow, 'name' => $data['program']]);
            }

            $hall = $this->resolveHall($halls, $data['hall']);
            if ($hall === 'missing') {
                $errors[] = __('Row :row: hall not found: :name.', ['row' => $excelRow, 'name' => $data['hall']]);
            } elseif ($hall === 'ambiguous') {
                $errors[] = __('Row :row: hall name is ambiguous: :name.', ['row' => $excelRow, 'name' => $data['hall']]);
            }

            $rows[] = [
                'excel_row' => $excelRow,
                'data' => $data,
                'program_id' => $program instanceof Program ? $program->id : null,
                'department_id' => $program instanceof Program ? $program->department_id : null,
                'hall_id' => $hall instanceof Hall ? $hall->id : null,
                'errors' => array_values(array_unique($errors)),
            ];
        }

        return ['errors' => [], 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $row  one parse() row with no errors
     * @return array{ok: bool, user_id: ?int, password: ?string, errors: list<string>}
     */
    public function importRow(array $row): array
    {
        $data = is_array($row['data'] ?? null) ? $row['data'] : [];
        $password = $this->generatePassword();

        try {
            $userId = DB::transaction(function () use ($data, $row, $password): int {
                $user = User::query()->create([
                    'name' => trim(($data['firstname'] ?? '').' '.($data['lastname'] ?? '')),
                    'username' => (string) $data['index_number'],
                    'email' => ($data['email'] ?? '') !== '' ? (string) $data['email'] : null,
                    'email_verified_at' => now(),
                    'password' => $password,
                    'must_change_password' => true,
                    'type' => 'student',
                    'active' => true,
                ]);

                Student::query()->forceCreate([
                    'user_id' => $user->id,
                    'index_number' => (string) $data['index_number'],
                    'admission_index' => (string) $data['index_number'],
                    'lastname' => (string) $data['lastname'],
                    'firstname' => (string) $data['firstname'],
                    'othernames' => ($data['othernames'] ?? '') !== '' ? (string) $data['othernames'] : null,
                    'date_of_birth' => $data['date_of_birth'],
                    'gender' => $data['gender'],
                    'nationality' => 'Ghanaian',
                    'contact_address' => '',
                    'phone_number' => $data['phone_number'],
                    'program_id' => $row['program_id'] ?? null,
                    'department_id' => $row['department_id'] ?? null,
                    'hall_id' => $row['hall_id'] ?? null,
                    'current_year' => (string) $data['level'],
                    'approved' => true,
                    'is_new' => true,
                    'imported_at' => now(),
                    'profile_pic' => null,
                ]);

                return (int) $user->id;
            });

            return ['ok' => true, 'user_id' => $userId, 'password' => $password, 'errors' => []];
        } catch (Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'user_id' => null,
                'password' => null,
                'errors' => [__('Row :row: could not create student.', ['row' => $row['excel_row'] ?? '?'])],
            ];
        }
    }

    private function resolveProgram($programs, string $name): Program|string
    {
        $needle = mb_strtolower(trim($name));
        if ($needle === '') {
            return 'missing';
        }

        $matches = $programs->filter(fn (Program $p): bool => mb_strtolower(trim($p->name)) === $needle)->values();

        return match (true) {
            $matches->count() === 0 => 'missing',
            $matches->count() > 1 => 'ambiguous',
            default => $matches->first(),
        };
    }

    private function resolveHall($halls, string $name): Hall|string
    {
        $needle = mb_strtolower(trim($name));
        if ($needle === '') {
            return 'missing';
        }

        $matches = $halls->filter(fn (Hall $h): bool => mb_strtolower(trim($h->name)) === $needle)->values();

        return match (true) {
            $matches->count() === 0 => 'missing',
            $matches->count() > 1 => 'ambiguous',
            default => $matches->first(),
        };
    }

    private function normalizeHeader(mixed $header): string
    {
        if (! is_scalar($header)) {
            return '';
        }

        $value = mb_strtolower(trim((string) $header));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $value), '_');
    }

    private function generatePassword(int $length = 10): string
    {
        // Unambiguous alphabet (no 0/O/1/l/I).
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $alphabet[random_int(0, $max)];
        }

        return $password;
    }
}
