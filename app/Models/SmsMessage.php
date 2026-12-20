<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Metadata-only SMS log row. One row per provider request. Never stores the
 * message body (credentials flow through SMS).
 */
class SmsMessage extends Model
{
    protected $table = 'sms_messages';

    protected $fillable = [
        'event',
        'recipient_count',
        'recipient_masked',
        'status',
        'reason',
        'provider_code',
        'provider_message_id',
        'segments',
        'credits',
        'sent_date',
    ];

    protected function casts(): array
    {
        return [
            'recipient_count' => 'integer',
            'segments' => 'integer',
            'credits' => 'integer',
            'sent_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SmsMessage $message): void {
            if (empty($message->sent_date)) {
                $message->sent_date = now()->toDateString();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function record(array $data): self
    {
        return static::query()->create(array_merge([
            'status' => 'sent',
            'segments' => 1,
            'credits' => 0,
            'recipient_count' => 1,
            'sent_date' => now()->toDateString(),
        ], $data));
    }

    public static function maskPhone(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        if (strlen($phone) <= 4) {
            return str_repeat('•', strlen($phone));
        }

        return substr($phone, 0, 3).str_repeat('•', max(1, strlen($phone) - 5)).substr($phone, -2);
    }
}
