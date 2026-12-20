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
 * Broadcast SMS: one message to many recipients, chunked into provider-sized
 * requests and sliced to whatever the daily caps still allow.
 */
final class SendSmsBatchJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @param  list<string>  $phones
     */
    public function __construct(
        public readonly string $event,
        public readonly array $phones,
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
        $chunkSize = max(1, (int) config('sms.batch_size', 500));

        foreach (array_chunk(array_values($this->phones), $chunkSize) as $chunk) {
            $allowed = $counter->reserveUpTo($this->event, count($chunk), $segments);

            if ($allowed === 0) {
                SmsMessage::record([
                    'event' => $this->event,
                    'recipient_count' => count($chunk),
                    'status' => 'skipped',
                    'reason' => 'daily_cap',
                    'segments' => $segments,
                    'credits' => 0,
                ]);

                continue;
            }

            $slice = array_slice($chunk, 0, $allowed);
            $result = $client->send($slice, $this->message);

            if (! $result->ok) {
                $counter->release($this->event, $allowed * $segments);
            }

            SmsMessage::record([
                'event' => $this->event,
                'recipient_count' => count($slice),
                'status' => $result->ok ? 'sent' : 'failed',
                'reason' => $result->reason,
                'provider_code' => $result->code,
                'segments' => $segments,
                'credits' => $result->ok ? $allowed * $segments : 0,
            ]);

            if (! $result->ok) {
                if ($result->reason === SmsResult::REASON_UNAVAILABLE) {
                    throw new RuntimeException('mNotify unavailable; will retry.');
                }

                break;
            }
        }
    }
}
