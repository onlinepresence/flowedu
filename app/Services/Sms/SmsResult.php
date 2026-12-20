<?php

declare(strict_types=1);

namespace App\Services\Sms;

/**
 * Outcome of an mNotify call, reduced to what the UI may safely show.
 * Raw provider payloads stay in the log, never in this object's message.
 */
final class SmsResult
{
    public const REASON_NOT_CONFIGURED = 'not_configured';

    public const REASON_INVALID_KEY = 'invalid_key';

    public const REASON_INSUFFICIENT_BALANCE = 'insufficient_balance';

    public const REASON_SENDER_NOT_APPROVED = 'sender_not_approved';

    public const REASON_INVALID_RECIPIENT = 'invalid_recipient';

    public const REASON_UNAVAILABLE = 'unavailable';

    public const REASON_UNKNOWN = 'unknown';

    /**
     * @param  array<string, mixed>  $raw
     */
    private function __construct(
        public readonly bool $ok,
        public readonly ?string $reason = null,
        public readonly ?string $code = null,
        public readonly ?string $providerMessage = null,
        public readonly ?int $balance = null,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function success(?string $code = null, ?string $messageId = null, array $raw = []): self
    {
        return new self(true, code: $code, providerMessage: $messageId, raw: $raw);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function balance(int $balance, array $raw = []): self
    {
        return new self(true, balance: $balance, raw: $raw);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function failure(string $reason, ?string $code = null, ?string $providerMessage = null, array $raw = []): self
    {
        return new self(false, $reason, $code, $providerMessage, null, $raw);
    }

    public function userMessage(): string
    {
        return match ($this->reason) {
            self::REASON_NOT_CONFIGURED => __('SMS is not set up yet. Add your mNotify credentials first.'),
            self::REASON_INVALID_KEY => __('mNotify rejected the API key. Check it in SMS settings.'),
            self::REASON_INSUFFICIENT_BALANCE => __('Your mNotify balance is too low to send this message.'),
            self::REASON_SENDER_NOT_APPROVED => __('The sender ID is not approved on your mNotify account.'),
            self::REASON_INVALID_RECIPIENT => __('This phone number was rejected by mNotify.'),
            self::REASON_UNAVAILABLE => __('mNotify is unavailable right now. Try again later.'),
            default => __('The SMS could not be sent. Check the SMS settings or try again.'),
        };
    }
}
