<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/**
 * SMS configuration, stored in the settings table (credentials never leave
 * the database). Read at the point of use with a per-request memo only.
 */
final class SmsSettings
{
    private ?array $memo = null;

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        if ($this->memo === null) {
            $this->memo = Setting::query()
                ->where('setting_key', 'like', 'sms.%')
                ->pluck('setting_value', 'setting_key')
                ->map(fn ($value) => (string) $value)
                ->all();
        }

        return $this->memo;
    }

    public function flush(): void
    {
        $this->memo = null;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function apiKey(): ?string
    {
        $raw = trim((string) $this->get('sms.api_key', ''));
        if ($raw === '') {
            return null;
        }

        try {
            $plain = Crypt::decryptString($raw);
        } catch (\Throwable) {
            return null;
        }

        return trim($plain) !== '' ? trim($plain) : null;
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey() !== null;
    }

    public function apiKeyHint(): ?string
    {
        $key = $this->apiKey();
        if ($key === null) {
            return null;
        }

        return strlen($key) <= 4 ? str_repeat('•', strlen($key)) : str_repeat('•', 6).substr($key, -4);
    }

    public function senderId(): string
    {
        return trim((string) $this->get('sms.sender_id', ''));
    }

    public function baseUrl(): string
    {
        $value = trim((string) $this->get('sms.base_url', ''));

        return $value !== '' ? rtrim($value, '/') : rtrim((string) config('sms.base_url'), '/');
    }

    public function enabled(): bool
    {
        return $this->get('sms.enabled', '0') === '1';
    }

    public function isConfigured(): bool
    {
        return $this->hasApiKey() && $this->senderId() !== '';
    }

    public function dailyCap(): int
    {
        return max(0, (int) $this->get('sms.daily_cap', '0'));
    }

    public function eventEnabled(string $event): bool
    {
        return $this->get('sms.event.'.$event, '0') === '1';
    }

    public function eventCap(string $event): int
    {
        return max(0, (int) $this->get('sms.event.'.$event.'.cap', '0'));
    }

    public function template(string $event): string
    {
        $override = trim((string) $this->get('sms.event.'.$event.'.template', ''));

        return $override !== '' ? $override : (string) config('sms.events.'.$event.'.template', '');
    }

    public function logRetentionDays(): int
    {
        return max(1, (int) $this->get('sms.log_retention_days', '30'));
    }

    /**
     * @param  array<string, array{value: string, type?: string, description?: string}>  $values
     */
    public function save(array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $meta) {
            $row = Setting::query()->firstOrNew(['setting_key' => $key]);
            $row->forceFill([
                'setting_value' => $meta['value'],
                'category' => 'sms',
                'data_type' => $meta['type'] ?? 'string',
                'description' => $meta['description'] ?? null,
                'updated_by' => $userId,
            ])->save();
        }

        $this->flush();
    }
}
