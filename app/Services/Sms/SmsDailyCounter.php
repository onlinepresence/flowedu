<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\SmsMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Daily SMS credit counters with optional caps.
 *
 * 0 means unlimited at both the global and the per-event level; the effective
 * limit is the smallest non-zero cap. Counters live in the cache for the day
 * and are re-seeded from today's log rows if the cache is cleared.
 */
final class SmsDailyCounter
{
    public function __construct(private readonly SmsSettings $settings) {}

    public function usedTotal(): int
    {
        return $this->seedAndRead($this->totalKey(), fn (): int => $this->logSum());
    }

    public function usedFor(string $event): int
    {
        return $this->seedAndRead($this->eventKey($event), fn (): int => $this->logSum($event));
    }

    /**
     * Reserve credits for one or more units, honouring both caps.
     *
     * @return int units actually allowed and reserved (0 when a cap blocks)
     */
    public function reserveUpTo(string $event, int $wantedUnits, int $creditsPerUnit): int
    {
        if ($wantedUnits <= 0 || $creditsPerUnit <= 0) {
            return 0;
        }

        return $this->withLock(function () use ($event, $wantedUnits, $creditsPerUnit): int {
            $total = $this->usedTotal();
            $eventUsed = $this->usedFor($event);
            $allowed = $wantedUnits;

            $globalCap = $this->settings->dailyCap();
            if ($globalCap > 0) {
                $allowed = min($allowed, intdiv(max(0, $globalCap - $total), $creditsPerUnit));
            }

            $eventCap = $this->settings->eventCap($event);
            if ($eventCap > 0) {
                $allowed = min($allowed, intdiv(max(0, $eventCap - $eventUsed), $creditsPerUnit));
            }

            $allowed = max(0, $allowed);
            if ($allowed === 0) {
                return 0;
            }

            $credits = $allowed * $creditsPerUnit;
            Cache::increment($this->totalKey(), $credits);
            Cache::increment($this->eventKey($event), $credits);

            return $allowed;
        });
    }

    public function reserve(string $event, int $credits): bool
    {
        return $this->reserveUpTo($event, 1, $credits) === 1;
    }

    /**
     * Give reserved credits back when the provider call did not deliver.
     */
    public function release(string $event, int $credits): void
    {
        if ($credits <= 0) {
            return;
        }

        $this->withLock(function () use ($event, $credits): int {
            foreach ([$this->totalKey(), $this->eventKey($event)] as $key) {
                $used = (int) Cache::get($key, 0);
                Cache::put($key, max(0, $used - $credits), $this->ttl());
            }

            return 0;
        });
    }

    private function seedAndRead(string $key, callable $seed): int
    {
        $ttl = $this->ttl();
        Cache::add($key, $seed(), $ttl);

        return (int) Cache::get($key, 0);
    }

    private function logSum(?string $event = null): int
    {
        try {
            if (! Schema::hasTable('sms_messages')) {
                return 0;
            }

            return (int) SmsMessage::query()
                ->where('sent_date', now()->toDateString())
                ->where('status', 'sent')
                ->when($event !== null, fn ($q) => $q->where('event', $event))
                ->sum('credits');
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLock(callable $callback): mixed
    {
        $lock = null;
        $acquired = false;

        try {
            $lock = Cache::lock('sms:cap-lock', 5);
            $acquired = $lock->get();
        } catch (Throwable) {
            $lock = null;
        }

        try {
            return $callback();
        } finally {
            if ($lock !== null && $acquired) {
                $lock->release();
            }
        }
    }

    private function totalKey(): string
    {
        return 'sms:used:'.now()->toDateString().':total';
    }

    private function eventKey(string $event): string
    {
        return 'sms:used:'.now()->toDateString().':event:'.$event;
    }

    private function ttl(): int
    {
        return max(60, now()->endOfDay()->addHour()->getTimestamp() - now()->getTimestamp());
    }
}
