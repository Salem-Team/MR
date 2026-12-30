<?php

namespace App\Services\Work;

use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Contract;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Project;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * When a project is created with billable budget lines, creates a linked client invoice (رسوم / أتعاب).
 */
class ProjectInitialInvoiceService
{
    private const ALLOWED_INVOICE_CURRENCIES = ['EGP', 'USD', 'EUR', 'GBP'];

    public static function createIfBillable(Project $project, ?int $actorUserId): ?Invoice
    {
        if (! $project->client_id) {
            return null;
        }

        $budget = is_array($project->budget) ? $project->budget : [];
        $fees = (float) ($budget['fees'] ?? 0);
        $honorarium = (float) ($budget['honorarium'] ?? 0);

        if ($fees <= 0 && $honorarium <= 0) {
            return null;
        }

        $client = Client::query()->find($project->client_id);
        if (! $client) {
            return null;
        }

        // عقد العميل له جدول دفعات: الفوترة تأتي منه عند التحصيل، وإلا فُوتر العميل مرتين
        $contract = Contract::query()->where('client_id', $client->id)->whereIn('status', ['draft', 'active'])
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $project->id))
            ->whereHas('paymentSchedules')->latest('id')->first();
        if ($contract) {
            ClientActivity::log($client->id, $actorUserId, 'invoice_skipped', 'لم تُنشأ فاتورة تلقائية للمشروع '.$project->code.': الفوترة من جدول دفعات العقد', 'Contract', $contract->id);

            return null;
        }

        $items = [];
        if ($fees > 0) {
            $items[] = [
                'description' => 'رسوم — مشروع '.$project->code.' ('.$project->name.')',
                'quantity' => 1,
                'rate' => $fees,
                'amount' => $fees,
            ];
        }
        if ($honorarium > 0) {
            $items[] = [
                'description' => 'أتعاب — مشروع '.$project->code.' ('.$project->name.')',
                'quantity' => 1,
                'rate' => $honorarium,
                'amount' => $honorarium,
            ];
        }

        if ($items === []) {
            return null;
        }

        $currency = strtoupper((string) ($project->currency ?? 'EGP'));
        if (! in_array($currency, self::ALLOWED_INVOICE_CURRENCIES, true)) {
            $currency = 'EGP';
        }

        $invoiceDate = now();
        $fiscalPeriod = FiscalPeriod::getPeriodForDate($invoiceDate);
        try {
            FiscalPeriod::assertOpenFor($invoiceDate, 'budget.total', $fiscalPeriod);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['budget.total' => 'الرسوم والأتعاب تُصدر فاتورة للعميل عند الحفظ. '.$e->getMessage().'. افتح فترة محاسبية من المالية، أو اكتب المبالغ صفراً.']);
        }

        $invoice = new Invoice([
            'client_id' => $client->id,
            'client_name' => $client->name,
            'client_email' => $client->email,
            'client_phone' => $client->phone,
            'client_address' => $client->address,
            'project_id' => $project->id,
            'items' => $items,
            'currency' => $currency,
            'status' => $currency === 'EGP' ? 'sent' : 'draft', // الأجنبية تنتظر سعر الصرف قبل ترحيلها
            'invoice_date' => $invoiceDate,
            'due_date' => $invoiceDate->copy()->addDays(30),
            'tax_rate' => 0,
            'description' => 'فاتورة تلقائية عند إنشاء المشروع: '.$project->code,
            'created_by' => $actorUserId,
            'fiscal_period_id' => $fiscalPeriod?->id,
            'sent_at' => $invoiceDate,
        ]);
        $invoice->calculateTotals();
        $invoice->save();

        ClientActivity::log(
            $client->id,
            $actorUserId,
            'invoice_created',
            'تم إنشاء فاتورة تلقائية: '.$invoice->invoice_number.' (مشروع '.$project->code.')',
            'Invoice',
            $invoice->id,
            null,
            $invoice->invoice_number
        );

        if ($actorUserId) {
            Cache::forget('invoices_index_stats_'.$actorUserId);
        }

        NotificationService::notifyUsersWithPermission(
            'finance.invoices.view',
            'activity',
            'فاتورة تلقائية من مشروع عميل',
            'فاتورة رقم '.$invoice->invoice_number.' — مشروع: '.$project->code,
            route('finance.invoices.show', $invoice->id),
            'عرض الفاتورة',
            null,
            $actorUserId
        );

        return $invoice;
    }
}
