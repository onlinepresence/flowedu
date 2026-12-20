<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\SmsMessage;
use App\Services\Sms\SmsSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Prunes the SMS log (metadata only) past its retention window, plus stale
 * one-time credentials CSV files.
 */
class PruneSmsMessagesCommand extends Command
{
    protected $signature = 'sms:prune';

    protected $description = 'Prune SMS log rows and expired student credentials files.';

    public function handle(SmsSettings $settings): int
    {
        $days = $settings->logRetentionDays();
        $cutoff = now()->subDays($days)->toDateString();

        $deleted = SmsMessage::query()
            ->where('sent_date', '<', $cutoff)
            ->delete();

        $removedFiles = 0;
        $disk = Storage::disk('local');
        $fileCutoff = now()->subHours((int) config('sms.credentials_retention_hours', 24))->getTimestamp();

        foreach ($disk->directories('student-credentials') as $directory) {
            foreach ($disk->files($directory) as $file) {
                if ($disk->lastModified($file) < $fileCutoff) {
                    $disk->delete($file);
                    $removedFiles++;
                }
            }
        }

        $this->info("Pruned {$deleted} SMS log row(s) and {$removedFiles} credentials file(s).");

        return self::SUCCESS;
    }
}
