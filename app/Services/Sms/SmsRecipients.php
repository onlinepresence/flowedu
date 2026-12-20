<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\Admin;
use App\Models\Student;
use App\Models\User;
use App\Support\PhoneNumber;

/**
 * Resolves and de-duplicates SMS recipients.
 */
final class SmsRecipients
{
    public static function normalize(?string $phone): ?string
    {
        return PhoneNumber::ghana($phone);
    }

    public static function forUser(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $phone = match ($user->type) {
            'student' => $user->student?->phone_number,
            'teacher' => $user->teacher?->phone_number,
            default => $user->admin?->phone_number,
        };

        return self::normalize(is_string($phone) ? $phone : null);
    }

    /**
     * Student + guardian phone numbers for personal (direct) events.
     *
     * @return list<string>
     */
    public static function forStudent(Student $student): array
    {
        $student->loadMissing('parentGuardians');

        $phones = array_merge(
            [(string) $student->phone_number],
            $student->parentGuardians->pluck('phone_number')->all(),
        );

        return self::clean($phones);
    }

    /**
     * Broadcast audience: active students only (approved, not graduated or
     * rejected, activated, active account, not currently suspended).
     *
     * @return list<string>
     */
    public static function broadcastStudentPhones(): array
    {
        return self::clean(
            Student::query()->communicationActive()->pluck('phone_number')->all()
        );
    }

    /**
     * @return list<string>
     */
    public static function adminPhones(): array
    {
        return self::clean(
            Admin::query()
                ->whereHas('user', fn ($q) => $q->where('active', true))
                ->pluck('phone_number')
                ->all()
        );
    }

    /**
     * @param  list<mixed>  $phones
     * @return list<string>
     */
    public static function clean(array $phones): array
    {
        $out = [];
        foreach ($phones as $phone) {
            $normalized = self::normalize(is_string($phone) ? $phone : null);
            if ($normalized !== null) {
                $out[$normalized] = true;
            }
        }

        return array_keys($out);
    }
}
