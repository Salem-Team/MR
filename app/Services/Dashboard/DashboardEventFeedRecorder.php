<?php

namespace App\Services\Dashboard;

use App\Models\Contract;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Project;
use App\Models\Task;
use Carbon\Carbon;

/**
 * Builds minimal payloads and pushes to dashboard_event_feed (does not touch counters/metrics).
 */
final class DashboardEventFeedRecorder
{
    public function __construct(
        private readonly DashboardEventFeedService $feed
    ) {}

    public function recordTask(Task $task): void
    {
        $tid = (int) ($task->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $task->loadMissing('project.client');

        $clientId = $task->project?->client_id !== null ? (int) $task->project->client_id : null;

        $payload = [
            'title' => 'مهمة: '.($task->name ?? ''),
            'description' => 'تحديث المهمة — الحالة: '.(string) ($task->status ?? ''),
            'status' => $task->status,
            'amount' => null,
        ];

        $at = $task->wasRecentlyCreated
            ? ($task->created_at ?? now())
            : ($task->updated_at ?? now());

        $this->feed->push($tid, 'task', (int) $task->id, $clientId, $payload, $at instanceof Carbon ? $at : now());
    }

    public function recordProjectCreated(Project $project): void
    {
        $tid = (int) ($project->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $project->loadMissing('client');

        $clientId = $project->client_id !== null ? (int) $project->client_id : null;

        $payload = [
            'title' => 'مشروع جديد: '.($project->name ?? ''),
            'description' => 'العميل: '.($project->client?->name ?? 'غير محدد'),
            'status' => $project->status,
            'amount' => null,
        ];

        $at = $project->created_at ?? now();

        $this->feed->push($tid, 'project', (int) $project->id, $clientId, $payload, $at instanceof Carbon ? $at : now());
    }

    public function recordContract(Contract $contract): void
    {
        $tid = (int) ($contract->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $contract->loadMissing('client');

        $clientId = $contract->client_id !== null ? (int) $contract->client_id : null;

        $label = $contract->subject ?: $contract->title ?: $contract->contract_number;
        $payload = [
            'title' => 'عقد: '.($label ?? ''),
            'description' => 'العميل: '.($contract->client?->name ?? 'غير محدد'),
            'status' => $contract->status,
            'amount' => $contract->value !== null ? (float) $contract->value : null,
        ];

        $at = $contract->wasRecentlyCreated
            ? ($contract->created_at ?? now())
            : ($contract->updated_at ?? now());

        $this->feed->push($tid, 'contract', (int) $contract->id, $clientId, $payload, $at instanceof Carbon ? $at : now());
    }

    public function recordInvoiceCreated(Invoice $invoice): void
    {
        $tid = (int) ($invoice->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $invoice->loadMissing('client');

        $clientId = $invoice->client_id !== null ? (int) $invoice->client_id : null;

        $payload = [
            'title' => 'فاتورة جديدة: '.($invoice->invoice_number ?? 'N/A'),
            'description' => 'فاتورة للعميل: '.($invoice->client?->name ?? 'غير محدد'),
            'amount' => (float) ($invoice->total ?? 0),
            'status' => $invoice->status,
        ];

        $at = $invoice->created_at ?? now();

        $this->feed->push($tid, 'invoice', (int) $invoice->id, $clientId, $payload, $at instanceof Carbon ? $at : now());
    }

    public function recordPayment(Payment $payment): void
    {
        $tid = (int) ($payment->tenant_id ?? 0);
        if ($tid <= 0) {
            return;
        }

        $payment->loadMissing(['client', 'invoice']);

        $clientId = $payment->client_id !== null
            ? (int) $payment->client_id
            : ($payment->invoice?->client_id !== null ? (int) $payment->invoice->client_id : null);

        $invNo = $payment->invoice_number ?? $payment->invoice?->invoice_number ?? 'N/A';
        $payload = [
            'title' => 'دفعة: '.$invNo,
            'description' => 'دفعة من العميل: '.($payment->client?->name ?? 'غير محدد'),
            'amount' => (float) ($payment->amount ?? 0),
            'status' => $payment->status,
            'client_name' => $payment->client?->name ?? 'غير محدد',
            'invoice_number' => (string) $invNo,
            'payment_date_label' => $payment->payment_date?->format('d M Y') ?? now()->format('d M Y'),
            'payment_method' => $payment->payment_method,
        ];

        $at = $payment->payment_date
            ? Carbon::parse($payment->payment_date)->startOfDay()->addHours(12)
            : ($payment->updated_at ?? $payment->created_at ?? now());

        $this->feed->push($tid, 'payment', (int) $payment->id, $clientId, $payload, $at instanceof Carbon ? $at : now());
    }
}
