<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Settings\SmsSettingsPage;
use App\Livewire\Admin\Students\StudentImportPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\ActsAsOwnerAdmin;
use Tests\Concerns\CreatesTestSchool;
use Tests\TestCase;

class SmsAndImportPagesTest extends TestCase
{
    use ActsAsOwnerAdmin;
    use CreatesTestSchool;
    use RefreshDatabase;

    public function test_owner_can_open_sms_settings_page(): void
    {
        $owner = $this->actingOwnerAdmin();

        Livewire::actingAs($owner)
            ->test(SmsSettingsPage::class)
            ->assertOk()
            ->assertSee('mNotify connection');
    }

    public function test_owner_can_open_student_import_page(): void
    {
        $owner = $this->actingOwnerAdmin();

        Livewire::actingAs($owner)
            ->test(StudentImportPage::class)
            ->assertOk()
            ->assertSee('Upload a student spreadsheet');
    }
}
