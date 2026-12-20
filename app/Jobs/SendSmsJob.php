<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Sms\MnotifyClient;
use App\Services\Sms\SmsDailyCounter;
use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSegments;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * One personalised SMS (message differs per recipient: credentials, decisions).
 */
final class SendSmsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly string $event,
        public readonly string $phone,
        public readonly string $message,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('sms-send')];
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(MnotifyClient $client, SmsDailyCounter $counter): void
    {
        $segments = SmsSegments::count($this->message)['segments'];

        if (! $counter->reserve($this->event, $segments)) {
            SmsMessage::record([
                'event' => $this->event,
                'recipient_count' => 1,
                'recipient_masked' => SmsMessage::maskPhone($this->phone),
                'status' => 'skipped',
                'reason' => 'daily_cap',
                'segments' => $segments,
                'credits' => 0,
            ]);

            return;
        }

        $result = $client->send([$this->phone], $this->message);

        if (! $result->ok) {
            $counter->release($this->event, $segments);
        }

        SmsMessage::record([
            'event' => $this->event,
            'recipient_count' => 1,
            'recipient_masked' => SmsMessage::maskPhone($this->phone),
            'status' => $result->ok ? 'sent' : 'failed',
            'reason' => $result->reason,
            'provider_code' => $result->code,
            'segments' => $segments,
            'credits' => $result->ok ? $segments : 0,
        ]);

        if (! $result->ok && $result->reason === SmsResult::REASON_UNAVAILABLE) {
            throw new RuntimeException('mNotify unavailable; will retry.');
        }
    }
}
