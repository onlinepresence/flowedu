<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Thin, defensive mNotify API client. Every failure is reduced to an
 * SmsResult reason; raw payloads are only kept for logging.
 */
final class MnotifyClient
{
    public function __construct(private readonly SmsSettings $settings) {}

    public function balance(?string $apiKey = null, ?string $baseUrl = null): SmsResult
    {
        $key = $apiKey ?? $this->settings->apiKey();
        if ($key === null || trim($key) === '') {
            return SmsResult::failure(SmsResult::REASON_NOT_CONFIGURED);
        }

        try {
            $response = Http::connectTimeout((int) config('sms.connect_timeout', 5))
                ->timeout((int) config('sms.timeout', 10))
                ->acceptJson()
                ->get($this->url('balance', $key, $baseUrl));
        } catch (ConnectionException $e) {
            report($e);

            return SmsResult::failure(SmsResult::REASON_UNAVAILABLE);
        } catch (\Throwable $e) {
            report($e);

            return SmsResult::failure(SmsResult::REASON_UNKNOWN);
        }

        if (! $response->successful()) {
            return $this->failureFrom($response);
        }

        $balance = $this->extractBalance($response);
        if ($balance === null) {
            return SmsResult::failure(
                SmsResult::REASON_UNKNOWN,
                (string) $response->status(),
                Str::limit(trim($response->body()), 200),
                ['http' => $response->status()],
            );
        }

        return SmsResult::balance($balance, ['http' => $response->status()]);
    }

    /**
     * @param  list<string>  $recipients
     */
    public function send(
        array $recipients,
        string $message,
        ?string $senderId = null,
        ?string $apiKey = null,
        ?string $baseUrl = null,
    ): SmsResult {
        $key = $apiKey ?? $this->settings->apiKey();
        $sender = trim($senderId ?? $this->settings->senderId());

        if ($key === null || $sender === '') {
            return SmsResult::failure(SmsResult::REASON_NOT_CONFIGURED);
        }

        $numbers = [];
        foreach ($recipients as $recipient) {
            $normalized = PhoneNumber::ghana(is_string($recipient) ? $recipient : null);
            if ($normalized !== null) {
                $numbers[$normalized] = true;
            }
        }
        $numbers = array_keys($numbers);

        if ($numbers === []) {
            return SmsResult::failure(SmsResult::REASON_INVALID_RECIPIENT);
        }

        $max = max(1, (int) config('sms.max_recipients_per_request', 1000));
        $numbers = array_slice($numbers, 0, $max);

        try {
            $response = Http::connectTimeout((int) config('sms.connect_timeout', 5))
                ->timeout((int) config('sms.timeout', 10))
                ->acceptJson()
                ->post($this->url('sms/quick', $key, $baseUrl), [
                    'recipient' => $numbers,
                    'sender' => $sender,
                    'message' => $message,
                    'is_schedule' => false,
                    'schedule_date' => '',
                ]);
        } catch (ConnectionException $e) {
            report($e);

            return SmsResult::failure(SmsResult::REASON_UNAVAILABLE);
        } catch (\Throwable $e) {
            report($e);

            return SmsResult::failure(SmsResult::REASON_UNKNOWN);
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $status = strtolower((string) ($json['status'] ?? ''));
        $code = (string) ($json['code'] ?? '');

        if ($response->successful() && ($status === 'success' || in_array($code, ['2000', '2001'], true))) {
            $summary = is_array($json['summary'] ?? null) ? $json['summary'] : [];
            $messageId = $summary['_id'] ?? $summary['message_id'] ?? null;

            return SmsResult::success($code ?: null, is_scalar($messageId) ? (string) $messageId : null, [
                'http' => $response->status(),
                'recipients' => count($numbers),
            ]);
        }

        return $this->failureFrom($response);
    }

    private function url(string $path, string $key, ?string $baseUrl = null): string
    {
        $base = rtrim($baseUrl !== null && trim($baseUrl) !== '' ? trim($baseUrl) : $this->settings->baseUrl(), '/');

        return $base.'/'.ltrim($path, '/').'?key='.rawurlencode($key);
    }

    private function extractBalance(Response $response): ?int
    {
        $body = trim($response->body());
        if ($body === '') {
            return null;
        }

        if (is_numeric($body)) {
            return (int) $body;
        }

        $json = json_decode($body, true);
        if (! is_array($json)) {
            return null;
        }

        foreach (['balance', 'sms_balance', 'credits'] as $key) {
            if (isset($json[$key]) && is_numeric($json[$key])) {
                return (int) $json[$key];
            }
        }

        foreach (['summary', 'data'] as $key) {
            if (is_array($json[$key] ?? null) && isset($json[$key]['balance']) && is_numeric($json[$key]['balance'])) {
                return (int) $json[$key]['balance'];
            }
        }

        return null;
    }

    private function failureFrom(Response $response): SmsResult
    {
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $message = trim((string) ($json['message'] ?? ''));
        $code = (string) ($json['code'] ?? $response->status());
        $haystack = mb_strtolower($message.' '.$response->status());

        $reason = match (true) {
            $response->status() === 401,
            $response->status() === 403,
            str_contains($haystack, 'api key'),
            str_contains($haystack, 'apikey'),
            str_contains($haystack, 'invalid key'),
            str_contains($haystack, 'unauthor') => SmsResult::REASON_INVALID_KEY,
            str_contains($haystack, 'balance'),
            str_contains($haystack, 'credit') => SmsResult::REASON_INSUFFICIENT_BALANCE,
            str_contains($haystack, 'sender') => SmsResult::REASON_SENDER_NOT_APPROVED,
            str_contains($haystack, 'recipient'),
            str_contains($haystack, 'number'),
            str_contains($haystack, 'phone') => SmsResult::REASON_INVALID_RECIPIENT,
            $response->status() >= 500,
            $response->status() === 429 => SmsResult::REASON_UNAVAILABLE,
            default => SmsResult::REASON_UNKNOWN,
        };

        return SmsResult::failure($reason, $code, $message !== '' ? $message : null, ['http' => $response->status()]);
    }
}
