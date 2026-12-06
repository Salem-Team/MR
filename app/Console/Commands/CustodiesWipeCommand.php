<?php

namespace App\Console\Commands;

use App\Models\Custody;
use App\Models\CustodyDocument;
use App\Models\CustodyExpense;
use App\Models\CustodyRenewal;
use App\Models\Finance\JournalEntry;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CustodiesWipeCommand extends Command
{
    protected $signature = 'custodies:wipe
                            {--force : تجاهل حماية الإنتاج وتخطي التأكيد عند الحاجة}
                            {--tenant= : حذف عهد هذا المستأجر فقط (tenant_id)}
                            {--all-tenants : حذف كل العهد لكل المستأجرين (خطير)}';

    protected $description = 'مسح بيانات العهد (مصروفات، مستندات، تجديدات، قيود مرتبطة) — للتطوير/الاختبار فقط';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('رفض التنفيذ في بيئة production. للمتابعة مرّر --force (غير موصى به).');

            return self::FAILURE;
        }

        $allTenants = (bool) $this->option('all-tenants');
        $tenantOpt = $this->option('tenant');
        if ($tenantOpt !== null && $tenantOpt !== '' && $allTenants) {
            $this->error('لا تجمع بين --tenant و --all-tenants.');

            return self::FAILURE;
        }

        $custodyQuery = Custody::withoutGlobalScope('tenant')->withTrashed();

        if ($allTenants) {
            $this->warn('سيتم مسح عهد جميع المستأجرين.');
        } elseif ($tenantOpt !== null && $tenantOpt !== '') {
            $tid = (int) $tenantOpt;
            $custodyQuery->where('tenant_id', $tid);
            $this->info("نطاق المستأجر: tenant_id = {$tid}");
        } else {
            $tenantCount = Tenant::query()->count();
            if ($tenantCount === 1) {
                $onlyId = (int) Tenant::query()->value('id');
                $custodyQuery->where(function ($q) use ($onlyId) {
                    $q->where('tenant_id', $onlyId)->orWhereNull('tenant_id');
                });
                $this->info("مستأجر واحد في القاعدة — تطبيق النطاق: tenant_id = {$onlyId} أو tenant_id فارغ");
            } else {
                $this->error('حدد --tenant=معرف أو مرّر --all-tenants لمسح كل العهد (يوجد أكثر من مستأجر).');

                return self::FAILURE;
            }
        }

        $ids = $custodyQuery->pluck('id')->all();
        if ($ids === []) {
            $this->info('لا توجد عهد مطابقة للنطاق — لا شيء لمسحه.');

            return self::SUCCESS;
        }

        $this->info('عدد العهد المراد مسحها: '.count($ids));

        if (! $this->option('force') && ! $this->confirm('تأكيد مسح هذه البيانات نهائياً؟', false)) {
            $this->warn('أُلغي الأمر.');

            return self::SUCCESS;
        }

        $counts = [
            'journal_entries' => 0,
            'custody_documents' => 0,
            'files_removed' => 0,
            'custody_expenses' => 0,
            'custody_renewals' => 0,
            'custodies' => 0,
        ];

        try {
            DB::transaction(function () use ($ids, &$counts) {
                $referenceType = Custody::class;

                $jeQuery = JournalEntry::withoutGlobalScope('tenant')
                    ->where('reference_type', $referenceType)
                    ->whereIn('reference_id', $ids);

                $jeIds = $jeQuery->pluck('id')->all();
                foreach ($jeIds as $jeId) {
                    $entry = JournalEntry::withoutGlobalScope('tenant')->find($jeId);
                    if ($entry) {
                        $entry->delete();
                        $counts['journal_entries']++;
                    }
                }

                $expenseIds = CustodyExpense::withTrashed()
                    ->whereIn('custody_id', $ids)
                    ->pluck('id')
                    ->all();

                $documents = CustodyDocument::query()
                    ->where(function ($q) use ($ids, $expenseIds) {
                        $q->whereIn('custody_id', $ids);
                        if ($expenseIds !== []) {
                            $q->orWhereIn('custody_expense_id', $expenseIds);
                        }
                    })
                    ->get();

                foreach ($documents as $doc) {
                    if ($doc->file_path) {
                        $disk = Storage::disk('public');
                        if ($disk->exists($doc->file_path)) {
                            $disk->delete($doc->file_path);
                            $counts['files_removed']++;
                        }
                    }
                    $doc->delete();
                    $counts['custody_documents']++;
                }

                $expenseQuery = CustodyExpense::withTrashed()->whereIn('custody_id', $ids);
                $counts['custody_expenses'] = (int) $expenseQuery->count();
                $expenseQuery->forceDelete();

                $renewalQuery = CustodyRenewal::query()->whereIn('custody_id', $ids);
                $counts['custody_renewals'] = (int) $renewalQuery->count();
                $renewalQuery->delete();

                $custodyQuery = Custody::withoutGlobalScope('tenant')
                    ->withTrashed()
                    ->whereIn('id', $ids);
                $counts['custodies'] = (int) $custodyQuery->count();
                $custodyQuery->forceDelete();
            });
        } catch (\Throwable $e) {
            $this->error('فشل المسح: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('تم المسح بنجاح:');
        $this->table(
            ['النوع', 'العدد'],
            collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all()
        );

        return self::SUCCESS;
    }
}
