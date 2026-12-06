<?php

namespace App\Console\Commands;

use App\Models\ClientFile;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * يُرسل إشعارات لمستخدمي finance.client_files.view عند اقتراب أو حلول موعد تجديد ملف عميل.
 * يعمل يومياً عبر الجدولة في routes/console.php.
 */
class NotifyClientFileRenewalsCommand extends Command
{
    protected $signature = 'notifications:client-file-renewals';

    protected $description = 'إشعارات اقتراب/حلول موعد تجديد ملفات العملاء';

    public function handle(): int
    {
        $daysBefore = max(0, (int) config('document_renewals.remind_days_before', 7));
        $today = Carbon::today();

        $count = 0;

        ClientFile::query()
            ->with(['client:id,name'])
            ->whereNotNull('renewal_date')
            ->cursor()
            ->each(function (ClientFile $file) use ($today, $daysBefore, &$count) {
                $renewDate  = Carbon::parse($file->renewal_date)->startOfDay();
                $beforeDate = $renewDate->copy()->subDays($daysBefore);

                // قبل X أيام
                if ($beforeDate->equalTo($today) && $file->renewal_week_before_notified_at === null) {
                    $this->send($file, 'before', $daysBefore);
                    $file->updateQuietly(['renewal_week_before_notified_at' => now()]);
                    $count++;

                    return;
                }

                // يوم الاستحقاق
                if ($renewDate->equalTo($today) && $file->renewal_due_notified_at === null) {
                    $this->send($file, 'due', $daysBefore);
                    $file->updateQuietly(['renewal_due_notified_at' => now()]);
                    $count++;
                }
            });

        if ($count > 0) {
            $this->info("Sent {$count} client-file renewal notification(s).");
        }

        return self::SUCCESS;
    }

    private function send(ClientFile $file, string $kind, int $daysBefore): void
    {
        $clientName   = $file->client?->name ?? $file->funder_name ?? 'عميل';
        $fileNumber   = $file->file_number ?? '#'.$file->id;
        $renewalTitle = ($file->renewal_title !== null && $file->renewal_title !== '')
            ? $file->renewal_title
            : "تجديد ملف {$fileNumber}";
        $when = Carbon::parse($file->renewal_date)->format('Y-m-d');

        if ($kind === 'due') {
            $title   = 'موعد تجديد ملف عميل اليوم';
            $message = "الملف «{$fileNumber}» — العميل: {$clientName} — الموعد: {$when}";
        } else {
            $title   = 'اقتراب موعد تجديد ملف عميل';
            $message = "خلال {$daysBefore} يوم/أيام: «{$renewalTitle}» — العميل: {$clientName} — الموعد: {$when}";
        }

        try {
            $actionUrl = route('finance.client-files.show', $file->id);
        } catch (\Throwable) {
            $actionUrl = '/finance/client-files/'.$file->id;
        }

        NotificationService::notifyUsersWithPermission(
            'finance.client_files.view',
            'client_file_renewal',
            $title,
            $message,
            $actionUrl,
            'فتح الملف',
            [
                'preference_key'   => 'client_file_renewal',
                'client_file_id'   => $file->id,
                'client_id'        => $file->client_id,
            ],
        );
    }
}
