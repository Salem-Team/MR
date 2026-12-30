<?php

namespace App\Services\Work;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractPaymentSchedule;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Payment;
use App\Services\ClientWorkflowService;
use App\Services\Finance\InvoiceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContractPaymentScheduleService
{
    /**
     * استبدال جدول الدفعات بالكامل مع حماية الصفوف المدفوعة.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<ContractPaymentSchedule>
     */
    public function replace(Contract $contract, array $rows): array
    {
        $contractValue = $contract->value;
        if ($contractValue === null) {
            throw ValidationException::withMessages([
                'rows' => 'يجب تحديد قيمة العقد قبل حفظ جدول الدفعات.',
            ]);
        }

        $existing = $contract->paymentSchedules()->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
        $paidExisting = $existing->filter(fn (ContractPaymentSchedule $row) => $row->isPaid());

        if ($rows === []) {
            if ($paidExisting->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'rows' => 'لا يمكن تفريغ جدول الدفعات لوجود دفعات مدفوعة.',
                ]);
            }

            return DB::transaction(function () use ($existing) {
                foreach ($existing as $model) {
                    $model->delete();
                }

                return [];
            });
        }

        $normalized = $this->normalizeRows($rows, (float) $contractValue);
        $this->assertPaidRowsPreserved($paidExisting, $normalized);

        return DB::transaction(function () use ($contract, $existing, $normalized, $paidExisting) {
            $keptIds = [];
            $saved = [];

            foreach ($normalized as $index => $row) {
                $id = $row['id'] ?? null;
                if ($id && $existing->has($id)) {
                    $model = $existing->get($id);
                    if ($model->isPaid()) {
                        // لا نغيّر المدفوع — نحدّث الترتيب فقط إن لزم
                        if ((int) $model->sort_order !== $index) {
                            $model->forceFill(['sort_order' => $index])->saveQuietly();
                        }
                        $keptIds[] = $model->id;
                        $saved[] = $model->fresh();

                        continue;
                    }

                    $model->update([
                        'title' => $row['title'],
                        'percentage' => $row['percentage'],
                        'amount' => $row['amount'],
                        'due_date' => $row['due_date'],
                        'milestone' => $row['milestone'],
                        'status' => $row['status'],
                        'sort_order' => $index,
                    ]);
                    $this->collect($contract, $model, $row);
                    $keptIds[] = $model->id;
                    $saved[] = $model->fresh();

                    continue;
                }

                $created = ContractPaymentSchedule::create([
                    'tenant_id' => $contract->tenant_id,
                    'contract_id' => $contract->id,
                    'title' => $row['title'],
                    'percentage' => $row['percentage'],
                    'amount' => $row['amount'],
                    'due_date' => $row['due_date'],
                    'milestone' => $row['milestone'],
                    'status' => $row['status'],
                    'sort_order' => $index,
                ]);
                $this->collect($contract, $created, $row);
                $keptIds[] = $created->id;
                $saved[] = $created;
            }

            foreach ($existing as $model) {
                if (in_array($model->id, $keptIds, true)) {
                    continue;
                }
                if ($model->isPaid() || $paidExisting->has($model->id)) {
                    throw ValidationException::withMessages([
                        'rows' => 'لا يمكن حذف دفعة بحالة «مدفوع».',
                    ]);
                }
                $model->delete();
            }

            return $saved;
        });
    }

    /**
     * دفعة أصبحت «مدفوعة»: فاتورة بالقسط وتحصيل مكتمل لها (نقدي ما لم تُحدد طريقة)، مرة واحدة. تُستدعى داخل معاملة.
     * عقد بلا عميل (موظف/جهة أخرى) ليس إيراداً فلا يُرحّل.
     */
    private function collect(Contract $contract, ContractPaymentSchedule $row, array $via): void
    {
        $key = 'contract-schedule-'.$row->id;
        if (! $row->isPaid() || ! $contract->client_id || (float) $row->amount <= 0
            || Payment::withTrashed()->where('idempotency_key', $key)->exists()) {
            return;
        }
        $user = auth()->user();
        if (! $user || ! app(ClientWorkflowService::class)->mayConfirmVisitFee($user)) {
            throw ValidationException::withMessages(['rows' => 'تسجيل دفعة كمدفوعة يحتاج صلاحية إنشاء الدفعات في الحسابات.']);
        }
        $period = FiscalPeriod::getPeriodForDate(now());
        if (! $period) {
            throw ValidationException::withMessages(['rows' => 'لا توجد فترة مالية لتاريخ اليوم، أنشئها من «الفترات المالية» أولاً.']);
        }
        $client = Client::withoutGlobalScopes()->find($contract->client_id);
        $currency = $contract->currency ?: 'EGP';
        if (in_array(strtoupper($currency), ['USD', 'EUR', 'GBP', 'SAR', 'AED'], true)) {
            throw ValidationException::withMessages(['rows' => 'العقد بعملة أجنبية ('.$currency.')؛ سجّل فاتورة الدفعة وتحصيلها من الحسابات لتكتب سعر الصرف.']);
        }
        $description = 'دفعة «'.$row->title.'» من العقد '.$contract->contract_number;
        $amount = (float) $row->amount;

        $invoice = app(InvoiceService::class)->createInvoice([
            'client_id' => $contract->client_id, 'client_name' => (string) $client?->name,
            'contract_id' => $contract->id, 'project_id' => $contract->project_id,
            'items' => [['description' => $description, 'quantity' => 1, 'rate' => $amount, 'amount' => $amount]],
            'subtotal' => $amount, 'tax_rate' => 0, 'tax_amount' => 0, 'total' => $amount,
            'currency' => $currency, 'status' => 'sent', 'due_date' => $row->due_date?->format('Y-m-d'),
            'description' => $description, 'fiscal_period_id' => $period->id,
        ]);

        Payment::create([
            'tenant_id' => $contract->tenant_id, 'invoice_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number,
            'client_id' => $contract->client_id, 'client_name' => (string) $client?->name,
            'amount' => $amount, 'currency' => $currency, 'status' => 'completed',
            'payment_method' => $via['payment_method'] ?? 'cash', 'bank_account_id' => $via['bank_account_id'] ?? null,
            'payment_date' => now(), 'processed_at' => now(), 'description' => $description,
            'fiscal_period_id' => $period->id, 'idempotency_key' => $key,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function normalizeRows(array $rows, float $contractValue): array
    {
        $out = [];
        $computedFromPct = [];

        foreach (array_values($rows) as $i => $raw) {
            if (! is_array($raw)) {
                throw ValidationException::withMessages([
                    "rows.$i" => 'صف غير صالح في جدول الدفعات.',
                ]);
            }

            $title = trim((string) ($raw['title'] ?? ''));
            if ($title === '') {
                throw ValidationException::withMessages([
                    "rows.$i.title" => 'عنوان الدفعة مطلوب.',
                ]);
            }

            $status = (string) ($raw['status'] ?? 'pending');
            if (! in_array($status, ContractPaymentSchedule::STATUSES, true)) {
                throw ValidationException::withMessages([
                    "rows.$i.status" => 'حالة الدفعة غير صالحة.',
                ]);
            }

            $percentage = $raw['percentage'] ?? null;
            $percentage = $percentage === '' || $percentage === null ? null : (float) $percentage;
            $amount = $raw['amount'] ?? null;
            $amount = $amount === '' || $amount === null ? null : (float) $amount;

            if ($percentage === null && $amount === null) {
                throw ValidationException::withMessages([
                    "rows.$i.amount" => 'يجب إدخال نسبة أو مبلغ لكل دفعة.',
                ]);
            }

            if ($percentage !== null && ($percentage < 0 || $percentage > 100)) {
                throw ValidationException::withMessages([
                    "rows.$i.percentage" => 'النسبة يجب أن تكون بين 0 و 100.',
                ]);
            }

            if ($amount !== null && $amount < 0) {
                throw ValidationException::withMessages([
                    "rows.$i.amount" => 'المبلغ لا يمكن أن يكون سالباً.',
                ]);
            }

            $dueDate = $raw['due_date'] ?? null;
            $dueDate = $dueDate === '' ? null : $dueDate;
            $milestone = isset($raw['milestone']) ? trim((string) $raw['milestone']) : null;
            $milestone = $milestone === '' ? null : $milestone;

            if ($dueDate === null && $milestone === null) {
                throw ValidationException::withMessages([
                    "rows.$i.due_date" => 'يجب تحديد تاريخ استحقاق أو معلم لكل دفعة.',
                ]);
            }

            $fromPct = false;
            if ($amount === null && $percentage !== null) {
                $amount = round($contractValue * ($percentage / 100), 2);
                $fromPct = true;
            } elseif ($percentage === null && $amount !== null && $contractValue > 0) {
                $percentage = round(($amount / $contractValue) * 100, 4);
            }

            $out[] = [
                'id' => isset($raw['id']) && $raw['id'] !== '' && $raw['id'] !== null ? (int) $raw['id'] : null,
                'title' => $title,
                'percentage' => $percentage,
                'amount' => round((float) $amount, 2),
                'due_date' => $dueDate,
                'milestone' => $milestone,
                'status' => $status,
                'payment_method' => $raw['payment_method'] ?? null,
                'bank_account_id' => $raw['bank_account_id'] ?? null,
                '_from_pct' => $fromPct,
            ];
            $computedFromPct[] = $fromPct;
        }

        $ids = array_filter(array_column($out, 'id'));
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'rows' => 'لا يمكن تكرار الصف نفسه في جدول الدفعات.',
            ]);
        }

        // تصحيح التقريب على آخر صف محسوب من النسبة
        if (in_array(true, $computedFromPct, true)) {
            $sum = array_sum(array_column($out, 'amount'));
            $diff = round($contractValue - $sum, 2);
            // Rounding only: each % row may be off by half of 0.01% of the value plus half a cent.
            $tolerance = count(array_filter($computedFromPct)) * ($contractValue * 0.00005 + 0.005);
            if (abs($diff) >= 0.01 && abs($diff) <= $tolerance) {
                for ($i = count($out) - 1; $i >= 0; $i--) {
                    if ($out[$i]['_from_pct'] && $out[$i]['amount'] + $diff >= 0) {
                        $out[$i]['amount'] = round($out[$i]['amount'] + $diff, 2);
                        if ($contractValue > 0) {
                            $out[$i]['percentage'] = round(($out[$i]['amount'] / $contractValue) * 100, 4);
                        }
                        break;
                    }
                }
            }
        }

        $total = round(array_sum(array_map(fn ($r) => (float) $r['amount'], $out)), 2);
        $expected = round($contractValue, 2);
        if (abs($total - $expected) > 0.01) {
            throw ValidationException::withMessages([
                'rows' => 'مجموع مبالغ الدفعات ('.number_format($total, 2).') يجب أن يساوي قيمة العقد ('.number_format($expected, 2).').',
            ]);
        }

        return array_map(function (array $row) {
            unset($row['_from_pct']);

            return $row;
        }, $out);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ContractPaymentSchedule>  $paidExisting
     * @param  list<array<string, mixed>>  $normalized
     */
    private function assertPaidRowsPreserved($paidExisting, array $normalized): void
    {
        $byId = [];
        foreach ($normalized as $row) {
            if ($row['id']) {
                $byId[$row['id']] = $row;
            }
        }

        foreach ($paidExisting as $paid) {
            if (! isset($byId[$paid->id])) {
                throw ValidationException::withMessages([
                    'rows' => 'لا يمكن حذف دفعة بحالة «مدفوع» ('.$paid->title.').',
                ]);
            }
            $incoming = $byId[$paid->id];
            if ($incoming['status'] !== 'paid') {
                throw ValidationException::withMessages([
                    'rows' => 'لا يمكن تغيير حالة الدفعة المدفوعة «'.$paid->title.'».',
                ]);
            }
            if (round((float) $incoming['amount'], 2) !== round((float) $paid->amount, 2)) {
                throw ValidationException::withMessages([
                    'rows' => 'لا يمكن تعديل مبلغ دفعة مدفوعة («'.$paid->title.'»).',
                ]);
            }
            if (trim((string) $incoming['title']) !== trim((string) $paid->title)) {
                throw ValidationException::withMessages([
                    'rows' => 'لا يمكن تعديل عنوان دفعة مدفوعة («'.$paid->title.'»).',
                ]);
            }
        }
    }

    /**
     * هل مجموع الدفعات الحالية يطابق قيمة العقد؟
     */
    public function scheduleMatchesContractValue(Contract $contract): bool
    {
        if ($contract->value === null) {
            return $contract->paymentSchedules()->count() === 0;
        }

        $sum = round((float) $contract->paymentSchedules()->sum('amount'), 2);
        if ($contract->paymentSchedules()->count() === 0) {
            return true; // لا جدول → لا تحذير عدم تطابق
        }

        return abs($sum - round((float) $contract->value, 2)) <= 0.01;
    }
}
