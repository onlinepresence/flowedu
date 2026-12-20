<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Livewire\Student\StudentSetupStatusPage;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Hall;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Services\Students\StudentSpreadsheetImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    private Program $program;

    private Hall $hall;

    protected function setUp(): void
    {
        parent::setUp();

        $faculty = Faculty::query()->create(['name' => 'Science']);
        $department = Department::query()->create(['name' => 'Computer Science', 'faculty_id' => $faculty->id]);
        $this->program = Program::query()->create([
            'name' => 'BSc Computer Science',
            'department_id' => $department->id,
            'certificate' => 'Degree',
            'cost' => 0,
            'program_length' => 4,
        ]);
        $this->hall = Hall::query()->create(['name' => 'Unity Hall', 'cost' => 0, 'period' => 'per_year']);
    }

    public function test_valid_rows_are_parsed_and_imported_with_provenance_and_forced_password_change(): void
    {
        $path = $this->csv([
            $this->header(),
            'IDX001,Mensah,Kwame,Kofi,kwame@example.test,0241111111,male,2003-05-14,BSc Computer Science,Unity Hall,100',
            'IDX002,Owusu,Ama,,,0242222222,female,2004-06-01,BSc Computer Science,Unity Hall,200',
        ]);

        $service = app(StudentSpreadsheetImportService::class);
        $parsed = $service->parse($path);

        $this->assertSame([], $parsed['errors']);
        $this->assertCount(2, $parsed['rows']);
        $this->assertSame([], $parsed['rows'][0]['errors']);
        $this->assertSame($this->program->id, $parsed['rows'][0]['program_id']);
        $this->assertSame($this->hall->id, $parsed['rows'][0]['hall_id']);

        $result = $service->importRow($parsed['rows'][0]);
        $this->assertTrue($result['ok']);
        $this->assertNotEmpty($result['password']);

        $user = User::query()->where('username', 'IDX001')->firstOrFail();
        $this->assertTrue((bool) $user->must_change_password);
        $this->assertSame('kwame@example.test', $user->email);

        $student = $user->student;
        $this->assertNotNull($student);
        $this->assertTrue((bool) $student->approved);
        $this->assertTrue((bool) $student->is_new);
        $this->assertNotNull($student->imported_at);
        $this->assertSame($this->program->id, $student->program_id);
        $this->assertSame($this->program->department_id, $student->department_id);

        // Row without email: user email stays null (column is nullable).
        $second = $service->importRow($parsed['rows'][1]);
        $this->assertTrue($second['ok']);
        $this->assertNull(User::query()->where('username', 'IDX002')->value('email'));
    }

    public function test_duplicates_and_unknown_names_are_row_errors_not_file_errors(): void
    {
        $path = $this->csv([
            $this->header(),
            'IDX003,Mensah,Kwame,,,0243333333,male,2003-05-14,BSc Computer Science,Unity Hall,100',
            'IDX003,Other,Kwame,,,0244444444,male,2003-05-14,BSc Computer Science,Unity Hall,100',
            'IDX004,Mensah,Kojo,,,0245555555,male,2003-05-14,Unknown Program,Unity Hall,100',
            'IDX005,Mensah,Yaw,,,0246666666,male,2003-05-14,BSc Computer Science,Unknown Hall,100',
        ]);

        $parsed = app(StudentSpreadsheetImportService::class)->parse($path);

        $this->assertSame([], $parsed['errors']);
        $this->assertCount(4, $parsed['rows']);
        $this->assertSame([], $parsed['rows'][0]['errors']);
        $this->assertNotEmpty($parsed['rows'][1]['errors']);
        $this->assertNotEmpty($parsed['rows'][2]['errors']);
        $this->assertNotEmpty($parsed['rows'][3]['errors']);

        $this->assertStringContainsString('duplicated', implode(' ', $parsed['rows'][1]['errors']));
        $this->assertStringContainsString('program not found', implode(' ', $parsed['rows'][2]['errors']));
        $this->assertStringContainsString('hall not found', implode(' ', $parsed['rows'][3]['errors']));
    }

    public function test_missing_required_columns_and_missing_phone_are_reported(): void
    {
        $service = app(StudentSpreadsheetImportService::class);

        $parsed = $service->parse($this->csv(['index_number,lastname', 'IDX100,Doe']));
        $this->assertNotEmpty($parsed['errors']);

        $parsed = $service->parse($this->csv([
            $this->header(),
            'IDX101,Doe,John,,,,male,2003-05-14,BSc Computer Science,Unity Hall,100',
        ]));
        $this->assertNotEmpty($parsed['rows'][0]['errors']);
        $this->assertStringContainsString('phone number', implode(' ', $parsed['rows'][0]['errors']));
    }

    public function test_imported_student_activation_skips_index_reassignment(): void
    {
        $path = $this->csv([
            $this->header(),
            'IDX200,Mensah,Kwame,,,0247777777,male,2003-05-14,BSc Computer Science,Unity Hall,100',
        ]);

        $service = app(StudentSpreadsheetImportService::class);
        $row = $service->parse($path)['rows'][0];
        $this->assertTrue($service->importRow($row)['ok']);

        $student = Student::query()->where('index_number', 'IDX200')->firstOrFail();
        $student->parentGuardians()->create([
            'name' => 'Parent',
            'relationship' => 'Father',
            'phone_number' => '0248888888',
        ]);

        Livewire::actingAs($student->user)
            ->test(StudentSetupStatusPage::class)
            ->set('confirmDetails', false)
            ->call('activate')
            ->assertHasErrors('activate');

        Livewire::actingAs($student->user)
            ->test(StudentSetupStatusPage::class)
            ->set('confirmDetails', true)
            ->call('activate')
            ->assertHasNoErrors()
            ->assertRedirect(route('student.dashboard'));

        $student->refresh();
        $this->assertSame('IDX200', $student->index_number);
        $this->assertFalse((bool) $student->is_new);
    }

    /**
     * @return list<string>
     */
    private function header(): string
    {
        return 'index_number,lastname,firstname,othernames,email,phone_number,gender,date_of_birth,program,hall,level';
    }

    /**
     * @param  list<string>  $lines
     */
    private function csv(array $lines): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('student_import_', true).'.csv';
        file_put_contents($path, implode("\n", $lines));

        return $path;
    }
}
