<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Sms\SmsSettings;

/**
 * Whether SMS is actually usable: configured (DB credentials), enabled and
 * not demo mode. Mirrors MailSetup.
 */
final class SmsSetup
{
    public static function isConfigured(): bool
    {
        if ((bool) config('college.demo_mode', false)) {
            return false;
        }

        try {
            return app(SmsSettings::class)->isConfigured();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function isAvailable(): bool
    {
        return self::isConfigured()
            && app(SmsSettings::class)->enabled();
    }
}
