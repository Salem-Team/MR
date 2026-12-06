<?php

namespace App\Console\Commands;

use App\Models\ClientDocument;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class NotifyClientDocumentRenewalsCommand extends Command
{
    protected $signature = 'notifications:client-document-renewals';

    protected $description = 'إشعارات مستخدمي clients.view عند اقتراب أو حلول موعد تجديد مستند عميل';

    public function handle(): int
    {
        $daysBefore = max(0, (int) config('document_renewals.remind_days_before', 7));
        $today = Carbon::today();

        $query = ClientDocument::query()
            ->with(['client:id,name'])
            ->whereNotNull('renew_at');

        $count = 0;

        foreach ($query->cursor() as $doc) {
            $renew = Carbon::parse($doc->renew_at)->startOfDay();
            $beforeDate = $renew->copy()->subDays($daysBefore);

            if ($beforeDate->equalTo($today) && $doc->renewal_week_before_notified_at === null) {
                $this->notifyFor($doc, 'before', $daysBefore);
                $doc->update(['renewal_week_before_notified_at' => now()]);
                $count++;

                continue;
            }

            if ($renew->equalTo($today) && $doc->renewal_due_notified_at === null) {
                $this->notifyFor($doc, 'due', $daysBefore);
                $doc->update(['renewal_due_notified_at' => now()]);
                $count++;
            }
        }

        if ($count > 0) {
            $this->info("Sent {$count} client document renewal notification(s).");
        }

        return self::SUCCESS;
    }

    private function notifyFor(ClientDocument $doc, string $kind, int $daysBefore): void
    {
        $clientName = $doc->client?->name ?? 'عميل';
        $title = $kind === 'due'
            ? 'موعد تجديد مستند اليوم'
            : 'اقتراب موعد تجديد مستند';
        $when = Carbon::parse($doc->renew_at)->format('Y-m-d');
        $reminderTitle = $doc->renewal_title ?: $doc->name;
        $message = $kind === 'due'
            ? "المستند «{$reminderTitle}» — العميل: {$clientName} — تاريخ التجديد: {$when}"
            : "خلال {$daysBefore} يوم/أيام يحل موعد تجديد المستند «{$reminderTitle}» — العميل: {$clientName} — التاريخ: {$when}";

        NotificationService::notifyUsersWithPermission(
            'clients.view',
            'document_renewal',
            $title,
            $message,
            route('clients.show', ['client' => $doc->client_id]).'#documents',
            'فتح ملف العميل',
            [
                'preference_key' => 'document_renewal',
                'client_document_id' => $doc->id,
                'client_id' => $doc->client_id,
            ],
            null,
        );
    }
}
