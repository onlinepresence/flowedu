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

    public function test_setup_modal_opens_and_closes(): void
    {
        $owner = $this->actingOwnerAdmin();

        Livewire::actingAs($owner)
            ->test(SmsSettingsPage::class)
            ->call('openSetup')
            ->assertSet('showSetup', true)
            ->assertDispatched('open-modal')
            ->call('closeSetup')
            ->assertSet('showSetup', false)
            ->assertDispatched('close-modal');
    }

    public function test_sending_rule_fields_toggle_client_side_without_saving(): void
    {
        $owner = $this->actingOwnerAdmin();

        Livewire::actingAs($owner)
            ->test(SmsSettingsPage::class)
            ->assertSeeHtml('x-data="{ smsOn: false }"')
            ->assertSeeHtml('x-bind:disabled="! smsOn"')
            ->assertSeeHtml('x-on:change="smsOn = $event.target.checked"');
    }

    public function test_event_toggles_bind_to_their_own_event_not_a_shared_position(): void
    {
        $owner = $this->actingOwnerAdmin();

        Livewire::actingAs($owner)
            ->test(SmsSettingsPage::class)
            ->set('tab', 'events')
            ->assertSeeHtml('wire:model="eventEnabled.admission_approved"')
            ->assertSeeHtml('wire:model="eventEnabled.import_credentials"')
            ->assertSeeHtml('wire:model="eventCaps.admission_approved"')
            ->assertSeeHtml('wire:model="eventCaps.import_credentials"')
            ->assertDontSeeHtml('wire:model="eventEnabled.0"')
            ->assertDontSeeHtml('wire:model="eventCaps.0"');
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
