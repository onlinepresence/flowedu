<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\DispatchesCollegeToasts;
use App\Models\SmsMessage;
use App\Services\Sms\MnotifyClient;
use App\Services\Sms\SmsDailyCounter;
use App\Services\Sms\SmsRecipients;
use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSegments;
use App\Services\Sms\SmsSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Livewire\Component;

class SmsSettingsPage extends Component
{
    use DispatchesCollegeToasts;

    public string $tab = 'connection';

    // Connection state
    public bool $configured = false;

    public bool $hasKey = false;

    public ?string $keyHint = null;

    public string $senderId = '';

    public bool $enabled = false;

    public int $dailyCap = 0;

    public int $logRetentionDays = 30;

    public ?int $balance = null;

    public string $balanceError = '';

    public string $balanceCheckedAt = '';

    // Setup modal
    public bool $showSetup = false;

    public string $apiKey = '';

    public string $setupSenderId = '';

    public string $baseUrl = '';

    public bool $allowUnverifiedSave = false;

    // Events
    /** @var array<string, bool> */
    public array $eventEnabled = [];

    /** @var array<string, int> */
    public array $eventCaps = [];

    // Test send
    public string $testPhone = '';

    public string $testMessage = '';

    public bool $testSent = false;

    public string $testResult = '';

    public function mount(SmsSettings $settings): void
    {
        abort_unless(auth()->user()?->canAdmin('admin.nav_settings_sms') ?? false, 403);

        $this->loadSettings($settings);
        $this->testMessage = (string) config('sms.events.import_credentials.template');
        $this->refreshBalance();
    }

    public function updatedTab(string $tab): void
    {
        if ($tab === 'connection') {
            $this->refreshBalance();
        }
    }

    public function openSetup(SmsSettings $settings): void
    {
        $this->resetErrorBag();
        $this->apiKey = '';
        $this->setupSenderId = $settings->senderId();
        $this->baseUrl = (string) $settings->get('sms.base_url', '');
        $this->allowUnverifiedSave = false;
        $this->showSetup = true;
        $this->dispatch('open-modal', 'sms-setup');
    }

    public function closeSetup(): void
    {
        $this->showSetup = false;
        $this->dispatch('close-modal', 'sms-setup');
    }

    public function refreshBalance(): void
    {
        $this->balanceError = '';

        if (! $this->configured) {
            $this->balance = null;

            return;
        }

        $cached = Cache::remember(
            'sms:balance',
            max(5, (int) config('sms.balance_cache_seconds', 60)),
            function (): array {
                $result = app(MnotifyClient::class)->balance();

                return [
                    'ok' => $result->ok,
                    'balance' => $result->balance,
                    'reason' => $result->reason,
                    'at' => now()->toIso8601String(),
                ];
            }
        );

        $this->balance = is_int($cached['balance'] ?? null) ? $cached['balance'] : null;
        $this->balanceCheckedAt = (string) ($cached['at'] ?? '');
        if (! ($cached['ok'] ?? false)) {
            $this->balanceError = SmsResult::failure(
                (string) ($cached['reason'] ?? SmsResult::REASON_UNKNOWN)
            )->userMessage();
        }
    }

    public function saveSetup(SmsSettings $settings): void
    {
        $this->validate([
            'apiKey' => ['nullable', 'string', 'max:500'],
            'setupSenderId' => ['required', 'string', 'max:11'],
            'baseUrl' => ['nullable', 'url', 'max:255'],
        ]);

        if ($this->apiKey === '' && ! $settings->hasApiKey()) {
            $this->addError('apiKey', __('Enter your mNotify API key.'));

            return;
        }

        $keyToUse = $this->apiKey !== '' ? $this->apiKey : null;
        $baseToUse = $this->baseUrl !== '' ? $this->baseUrl : null;

        if ($keyToUse !== null || $settings->hasApiKey()) {
            $probe = app(MnotifyClient::class)->balance($keyToUse, $baseToUse);
            if (! $probe->ok && ! $this->allowUnverifiedSave) {
                $this->addError('apiKey', $probe->userMessage());

                return;
            }
        }

        $values = [
            'sms.sender_id' => ['value' => trim($this->setupSenderId), 'description' => 'mNotify sender ID'],
            'sms.base_url' => ['value' => trim($this->baseUrl), 'description' => 'mNotify API base URL override'],
        ];

        if ($keyToUse !== null) {
            $values['sms.api_key'] = [
                'value' => Crypt::encryptString(trim($keyToUse)),
                'description' => 'mNotify API key (encrypted)',
            ];
        }

        $settings->save($values, auth()->id());
        Cache::forget('sms:balance');

        $this->showSetup = false;
        $this->dispatch('close-modal', 'sms-setup');
        $this->apiKey = '';
        $this->loadSettings($settings);
        $this->refreshBalance();
        $this->collegeToast(__('SMS credentials saved.'));
    }

    public function saveGeneral(SmsSettings $settings): void
    {
        $this->validate([
            'dailyCap' => ['required', 'integer', 'min:0', 'max:1000000'],
            'logRetentionDays' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $settings->save([
            'sms.enabled' => ['value' => $this->enabled ? '1' : '0', 'type' => 'boolean', 'description' => 'Enable SMS sending'],
            'sms.daily_cap' => ['value' => (string) $this->dailyCap, 'type' => 'integer', 'description' => 'Global daily credit cap (0 = unlimited)'],
            'sms.log_retention_days' => ['value' => (string) $this->logRetentionDays, 'type' => 'integer', 'description' => 'SMS log retention in days'],
        ], auth()->id());

        $this->collegeToast(__('SMS general settings saved.'));
    }

    public function saveEvents(SmsSettings $settings): void
    {
        foreach ($this->eventCaps as $event => $cap) {
            $this->validate([
                "eventCaps.{$event}" => ['integer', 'min:0', 'max:1000000'],
            ]);
        }

        $defs = [];
        foreach (array_keys(config('sms.events', [])) as $event) {
            $defs['sms.event.'.$event] = [
                'value' => ($this->eventEnabled[$event] ?? false) ? '1' : '0',
                'type' => 'boolean',
                'description' => 'SMS event: '.$event,
            ];
            $defs['sms.event.'.$event.'.cap'] = [
                'value' => (string) max(0, (int) ($this->eventCaps[$event] ?? 0)),
                'type' => 'integer',
                'description' => 'Daily credit cap for '.$event.' (0 = unlimited)',
            ];
        }

        $settings->save($defs, auth()->id());
        $this->collegeToast(__('SMS event settings saved.'));
    }

    public function sendTest(SmsSettings $settings): void
    {
        $this->validate([
            'testPhone' => ['required', 'string', 'max:30'],
            'testMessage' => ['required', 'string', 'max:320'],
        ]);

        $this->testSent = false;
        $this->testResult = '';

        if ((bool) config('college.demo_mode', false)) {
            $this->testSent = true;
            $this->testResult = __('SMS sending is disabled in demo mode.');

            return;
        }

        if (! $settings->isConfigured()) {
            $this->addError('testPhone', __('Add your mNotify credentials first.'));

            return;
        }

        $number = SmsRecipients::normalize($this->testPhone);
        if ($number === null) {
            $this->addError('testPhone', __('Enter a valid Ghana mobile number.'));

            return;
        }

        $segments = SmsSegments::count($this->testMessage)['segments'];
        $result = app(MnotifyClient::class)->send([$number], $this->testMessage);

        SmsMessage::record([
            'event' => 'test',
            'recipient_count' => 1,
            'recipient_masked' => SmsMessage::maskPhone($number),
            'status' => $result->ok ? 'sent' : 'failed',
            'reason' => $result->reason,
            'provider_code' => $result->code,
            'segments' => $segments,
            'credits' => $result->ok ? $segments : 0,
        ]);

        $this->testSent = true;
        $this->testResult = $result->ok
            ? __('Test SMS sent (:credits credit(s)).', ['credits' => $segments])
            : $result->userMessage();
    }

    public function render(SmsSettings $settings, SmsDailyCounter $counter): View
    {
        $events = [];
        foreach (config('sms.events', []) as $key => $meta) {
            $events[$key] = $meta + [
                'key' => $key,
                'segments' => SmsSegments::count($this->renderTemplatePreview($settings, $key))['segments'],
                'used' => $counter->usedFor($key),
            ];
        }

        return view('livewire.admin.settings.sms-settings-page', [
            'events' => $events,
            'usedToday' => $counter->usedTotal(),
            'recent' => SmsMessage::query()->latest('id')->limit(15)->get(),
        ])->layout('components.layouts.admin', [
            'title' => __('SMS & Notifications'),
            'headerTitle' => __('SMS & Notifications'),
            'headerDescription' => __('Connect mNotify, monitor your balance, and choose which system events send SMS.'),
        ]);
    }

    private function renderTemplatePreview(SmsSettings $settings, string $event): string
    {
        $template = $settings->template($event);

        return strtr($template, [
            '{school}' => 'School',
            '{name}' => 'Student Name',
            '{username}' => '0123456789',
            '{password}' => 'AbcdEfghij',
            '{url}' => 'https://school.edu/login',
            '{status}' => 'approved',
        ]);
    }

    private function loadSettings(SmsSettings $settings): void
    {
        $this->configured = $settings->isConfigured();
        $this->hasKey = $settings->hasApiKey();
        $this->keyHint = $settings->apiKeyHint();
        $this->senderId = $settings->senderId();
        $this->enabled = $settings->enabled();
        $this->dailyCap = $settings->dailyCap();
        $this->logRetentionDays = $settings->logRetentionDays();
        $this->baseUrl = (string) $settings->get('sms.base_url', '');

        foreach (array_keys(config('sms.events', [])) as $event) {
            $this->eventEnabled[$event] = $settings->eventEnabled($event);
            $this->eventCaps[$event] = $settings->eventCap($event);
        }
    }
}
