<?php

namespace App\Console\Commands;

use App\Models\Finance\Invoice;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class NotifyOverdueInvoicesCommand extends Command
{
    protected $signature = 'notifications:overdue-invoices';

    protected $description = 'Notify users with finance access about overdue (unpaid) invoices. Run daily via scheduler.';

    public function handle(): int
    {
        $overdue = Invoice::query()
            ->where('due_date', '<', now()->startOfDay())
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->get();

        if ($overdue->isEmpty()) {
            $this->info('No overdue invoices.');

            return self::SUCCESS;
        }

        $count = $overdue->count();
        $message = "يوجد {$count} فاتورة متأخرة السداد.";
        $actionUrl = route('finance.invoices.index');
        $actionLabel = 'عرض الفواتير';

        // Notify users who can view invoices (superadmin, admin; or add role 'finance' if you have one)
        $users = User::query()
            ->whereIn('role', ['superadmin', 'admin'])
            ->get();

        $notified = 0;
        foreach ($users as $user) {
            if (! in_array('finance.invoices.view', $user->getPermissionSlugs(), true)) {
                continue;
            }
            NotificationService::warning($user, 'فواتير متأخرة السداد', $message, $actionUrl, $actionLabel);
            $notified++;
        }

        $this->info("Notified {$notified} user(s) about {$count} overdue invoice(s).");

        return self::SUCCESS;
    }
}
