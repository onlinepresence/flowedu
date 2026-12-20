<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Jobs\SendSmsBatchJob;
use App\Jobs\SendSmsJob;
use App\Models\School;
use App\Support\SmsSetup;
use Illuminate\Support\Str;
use Throwable;

/**
 * The single entry point for SMS events. Never throws into the caller: SMS is
 * a side effect and must not break the main operation.
 */
final class SmsNotifier
{
    public function __construct(private readonly SmsSettings $settings) {}

    public function canSend(string $event): bool
    {
        if (! SmsSetup::isConfigured() || ! $this->settings->enabled()) {
            return false;
        }

        if (! is_array(config('sms.events.'.$event))) {
            return false;
        }

        return $this->settings->eventEnabled($event);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function render(string $event, array $data = []): string
    {
        $school = (string) (School::current()?->name ?? config('app.name'));

        $replacements = [
            '{school}' => Str::limit($school, 30, ''),
            '{name}' => (string) ($data['name'] ?? ''),
            '{username}' => (string) ($data['username'] ?? ''),
            '{password}' => (string) ($data['password'] ?? ''),
            '{url}' => (string) ($data['url'] ?? route('login')),
            '{status}' => (string) ($data['status'] ?? ''),
        ];

        return trim(strtr($this->settings->template($event), $replacements));
    }

    /**
     * Personalised event: one message, one recipient.
     *
     * @param  array<string, mixed>  $data
     */
    public function send(string $event, ?string $phone, array $data = []): bool
    {
        try {
            if (! $this->canSend($event)) {
                return false;
            }

            $number = SmsRecipients::normalize($phone);
            if ($number === null) {
                return false;
            }

            $message = $this->render($event, $data);
            if ($message === '') {
                return false;
            }

            SendSmsJob::dispatch($event, $number, $message);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Broadcast event: one message, many recipients (batched by the job).
     *
     * @param  list<string>  $phones
     * @param  array<string, mixed>  $data
     * @return int recipients queued
     */
    public function sendMany(string $event, array $phones, array $data = []): int
    {
        try {
            if (! $this->canSend($event)) {
                return 0;
            }

            $recipients = SmsRecipients::clean($phones);
            if ($recipients === []) {
                return 0;
            }

            $message = $this->render($event, $data);
            if ($message === '') {
                return 0;
            }

            SendSmsBatchJob::dispatch($event, $recipients, $message);

            return count($recipients);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{length: int, encoding: string, segments: int, recipients: int, credits: int}
     */
    public function estimate(string $event, array $data, int $recipients): array
    {
        $count = SmsSegments::count($this->render($event, $data));

        return [
            'length' => $count['length'],
            'encoding' => $count['encoding'],
            'segments' => $count['segments'],
            'recipients' => $recipients,
            'credits' => $count['segments'] * max(0, $recipients),
        ];
    }
}
