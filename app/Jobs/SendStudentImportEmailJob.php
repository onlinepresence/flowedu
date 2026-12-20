<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\Sms\SmsNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;

/**
 * Delivers imported-student credentials (email + optional SMS) off the request
 * cycle. The queue is drained by the minutely scheduled worker.
 */
final class SendStudentImportEmailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $userId,
        public readonly string $plainPassword,
        public readonly string $loginUrl,
        public readonly bool $sendEmail = true,
        public readonly bool $sendSms = true,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('sms-send')];
    }

    public function handle(SmsNotifier $sms): void
    {
        $user = User::query()->with(['student'])->find($this->userId);
        if ($user === null) {
            return;
        }

        $email = trim((string) $user->email);
        if ($this->sendEmail && $email !== '') {
            $html = view('emails.student-import-credentials', [
                'user' => $user,
                'student' => $user->student,
                'password' => $this->plainPassword,
                'loginUrl' => $this->loginUrl,
            ])->render();

            SendCollegeNotificationMailJob::dispatch(
                $email,
                __('Your student portal account is ready'),
                $html,
            );
        }

        if (! $this->sendSms) {
            return;
        }

        $phone = $user->student?->phone_number;
        if (is_string($phone) && $phone !== '') {
            $sms->send('import_credentials', $phone, [
                'username' => (string) $user->username,
                'password' => $this->plainPassword,
                'url' => $this->loginUrl,
                'name' => (string) $user->name,
            ]);
        }
    }
}
