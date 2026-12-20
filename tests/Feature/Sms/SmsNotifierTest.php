<?php

declare(strict_types=1);

namespace Tests\Feature\Sms;

use App\Models\SmsMessage;
use App\Services\Sms\MnotifyClient;
use App\Services\Sms\SmsDailyCounter;
use App\Services\Sms\SmsNotifier;
use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTestSchool;
use Tests\TestCase;

class SmsNotifierTest extends TestCase
{
    use CreatesTestSchool;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sms.rate_limits.sms-send' => 1000]);
        $this->createTestSchool(['name' => 'Test College']);
    }

    public function test_balance_is_parsed_from_plain_text(): void
    {
        $this->configureSms();

        Http::fake(['api.mnotify.com/api/balance*' => Http::response(250, 200)]);
        $result = app(MnotifyClient::class)->balance();
        $this->assertTrue($result->ok);
        $this->assertSame(250, $result->balance);
    }

    public function test_balance_is_parsed_from_json(): void
    {
        $this->configureSms();

        Http::fake(['api.mnotify.com/api/balance*' => Http::response(['status' => 'success', 'balance' => 42], 200)]);
        $this->assertSame(42, app(MnotifyClient::class)->balance()->balance);
    }

    public function test_personal_event_is_sent_and_logged_without_message_body(): void
    {
        $this->configureSms();

        Http::fake(['api.mnotify.com/api/sms/quick*' => Http::response([
            'status' => 'success',
            'code' => '2000',
            'summary' => ['_id' => 'msg-1'],
        ], 200)]);

        $this->assertTrue(app(SmsNotifier::class)->canSend('import_credentials'));

        $sent = app(SmsNotifier::class)->send('import_credentials', '0241234567', [
            'username' => 'IDX001',
            'password' => 'Secret1234',
            'url' => 'https://college.test/login',
        ]);

        $this->assertTrue($sent);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'sms/quick')
            && ($request->data()['recipient'] ?? []) === ['0241234567']);

        $this->assertDatabaseHas('sms_messages', [
            'event' => 'import_credentials',
            'status' => 'sent',
            'credits' => 1,
        ]);

        $row = SmsMessage::query()->firstOrFail();
        $this->assertStringNotContainsString('Secret1234', (string) json_encode($row->toArray()));
    }

    public function test_invalid_key_is_mapped_to_a_safe_reason(): void
    {
        $this->configureSms();

        Http::fake(['api.mnotify.com/api/sms/quick*' => Http::response([
            'status' => 'error',
            'code' => '4000',
            'message' => 'Invalid API key',
        ], 200)]);

        $result = app(MnotifyClient::class)->send(['0241234567'], 'Hello');
        $this->assertFalse($result->ok);
        $this->assertSame(SmsResult::REASON_INVALID_KEY, $result->reason);
        $this->assertStringNotContainsString('4000', $result->userMessage());
    }

    public function test_event_disabled_or_not_configured_sends_nothing(): void
    {
        Http::fake();

        // Not configured at all.
        $this->assertFalse(app(SmsNotifier::class)->send('import_credentials', '0241234567'));

        $this->configureSms(['sms.event.import_credentials' => ['value' => '0', 'type' => 'boolean']]);
        $this->assertFalse(app(SmsNotifier::class)->send('import_credentials', '0241234567'));

        Http::assertNothingSent();
        $this->assertDatabaseCount('sms_messages', 0);
    }

    public function test_daily_cap_zero_means_unlimited_and_positive_caps_block(): void
    {
        $this->configureSms(['sms.daily_cap' => ['value' => '5', 'type' => 'integer']]);
        $counter = app(SmsDailyCounter::class);

        $this->assertTrue($counter->reserve('import_credentials', 2));
        $this->assertTrue($counter->reserve('import_credentials', 2));
        $this->assertFalse($counter->reserve('import_credentials', 2));
        $this->assertSame(4, $counter->usedTotal());

        $this->configureSms(['sms.daily_cap' => ['value' => '0']]);
        $this->assertTrue($counter->reserve('import_credentials', 100));
    }

    public function test_event_cap_is_independent_of_global_cap(): void
    {
        $this->configureSms([
            'sms.daily_cap' => ['value' => '0'],
            'sms.event.import_credentials.cap' => ['value' => '3', 'type' => 'integer'],
        ]);
        $counter = app(SmsDailyCounter::class);

        $this->assertTrue($counter->reserve('import_credentials', 2));
        $this->assertFalse($counter->reserve('import_credentials', 2));
        $this->assertTrue($counter->reserve('admission_approved', 5));
    }

    public function test_batch_reservation_returns_units_allowed(): void
    {
        $this->configureSms(['sms.daily_cap' => ['value' => '5', 'type' => 'integer']]);
        $counter = app(SmsDailyCounter::class);

        $this->assertSame(2, $counter->reserveUpTo('results_published', 10, 2));
        $this->assertSame(0, $counter->reserveUpTo('results_published', 10, 2));
        $this->assertSame(1, $counter->reserveUpTo('results_published', 10, 1));
    }

    private function configureSms(array $overrides = []): void
    {
        $values = array_merge([
            'sms.api_key' => ['value' => Crypt::encryptString('test-key')],
            'sms.sender_id' => ['value' => 'SCHOOL'],
            'sms.enabled' => ['value' => '1', 'type' => 'boolean'],
            'sms.event.import_credentials' => ['value' => '1', 'type' => 'boolean'],
            'sms.event.admission_approved' => ['value' => '1', 'type' => 'boolean'],
            'sms.event.results_published' => ['value' => '1', 'type' => 'boolean'],
        ], $overrides);

        app(SmsSettings::class)->save($values);
    }
}
