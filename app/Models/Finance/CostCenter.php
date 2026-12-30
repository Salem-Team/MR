<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class CostCenter extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['tenant_id', 'code', 'name', 'project_id', 'branch_id', 'is_active', 'sub_statements', 'expense_types', 'spend_parties'];

    public const LISTS = ['sub_statements', 'expense_types', 'spend_parties'];

    protected $casts = ['is_active' => 'boolean', 'sub_statements' => 'array', 'expense_types' => 'array', 'spend_parties' => 'array'];

    protected static function booted(): void
    {
        // مركز رُبط بفرع لأول مرة: بنوده السابقة بلا فرع تصبح لفرعه (وما له فرع لا يُنقل)
        static::updated(function (self $center) {
            if ($center->wasChanged('branch_id') && $center->branch_id) {
                DB::table('journal_entry_lines')->where('cost_center_id', $center->id)->whereNull('branch_id')->update(['branch_id' => $center->branch_id]);
            }
        });
    }

    public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Branch::class);
    }

    /** مركز التكلفة التابع للمشروع: يُنشأ معه ويتغير اسمه وفرعه معه. */
    public static function syncForProject(Project $project): void
    {
        $center = static::withoutGlobalScope('tenant')->firstOrNew(['project_id' => $project->id]);
        $center->fill(['code' => $project->code ?: 'PRJ-'.$project->id, 'name' => $project->name, 'branch_id' => $project->branch_id]);
        if (! $center->exists) {
            $center->tenant_id = $project->tenant_id;
        }
        $isNew = ! $center->exists;
        $center->save();
        if ($isNew && $project->client_id && Project::query()->where('client_id', $project->client_id)->count() === 1) {
            $center->adoptClientEntries((int) $project->client_id);
        }
    }

    /**
     * ما قُيّد على العميل قبل فتح مشروعه (خامات، رسوم معاينة، فواتير) كان بلا مركز؛ يصير لمركز مشروعه الوحيد.
     * يغيّر المركز فقط لا المبالغ ولا الحسابات، ولا يمس بنداً له مركز.
     */
    private function adoptClientEntries(int $clientId): void
    {
        $sources = [
            'stock_issue' => 'stock_movements', 'stock_issue_return' => 'client_material_returns',
            'invoice' => 'invoices', 'payment' => 'payments', CreditNote::class => 'credit_notes',
        ];
        $entries = DB::table('journal_entries')->where('tenant_id', $this->tenant_id)->where(function ($q) use ($sources, $clientId) {
            foreach ($sources as $type => $table) {
                $q->orWhere(fn ($w) => $w->where('reference_type', $type)
                    ->whereIn('reference_id', DB::table($table)->select('id')->where('client_id', $clientId)));
            }
        })->pluck('id');
        // مع القيود العكسية، وإلا بقي أصل ملغى محمّلاً على المشروع
        $entries = $entries->merge(DB::table('journal_entries')->where('reference_type', 'journal_entry_reversal')->whereIn('reference_id', $entries)->pluck('id'));

        DB::table('journal_entry_lines')->whereIn('journal_entry_id', $entries)->whereNull('cost_center_id')
            ->whereIn('account_id', DB::table('chart_of_accounts')->select('id')->whereIn('account_type', ['revenue', 'expenses'])
                ->where(fn ($q) => $q->whereNull('cost_center_policy')->orWhere('cost_center_policy', '!=', 'not_accepted')))
            ->update(['cost_center_id' => $this->id]);
    }

    public static function idForProject(?int $projectId): ?int
    {
        return $projectId
            ? static::withoutGlobalScope('tenant')->where('project_id', $projectId)->value('id')
            : null;
    }

    /** مركز تكلفة العميل: مركز مشروعه الوحيد؛ بلا مشروع أو بأكثر من مشروع بلا مركز (لا تخمين). */
    public static function idForClient(?int $clientId): ?int
    {
        $ids = $clientId ? \App\Models\Project::query()->where('client_id', $clientId)->limit(2)->pluck('id') : collect();

        return $ids->count() === 1 ? static::idForProject($ids->first()) : null;
    }

    /** تحصيل لا يُعرف مشروعه: لا الفاتورة تحدده وللعميل أكثر من مشروع. */
    public static function collectionNeedsChoice(?Invoice $invoice, ?int $clientId): bool
    {
        $clientId = $invoice?->client_id ?? $clientId;

        return $clientId
            && ! app(\App\Services\Finance\JournalEntryService::class)->costCenterFor($invoice)
            && Project::query()->where('client_id', $clientId)->limit(2)->pluck('id')->count() > 1;
    }

    /** خيارات القوائم المنسدلة: النشطة، مع المختار حالياً ولو أوقف. */
    public static function options(array $include = []): Collection
    {
        return static::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_filter($include)))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'project_id']);
    }

    public static function existsRule(): Exists
    {
        return Rule::exists('cost_centers', 'id')->whereNull('deleted_at')->where(function ($query) {
            if (($tid = static::currentTenantId()) !== null) {
                $query->where('tenant_id', $tid);
            }
        });
    }

    public function isUsed(): bool
    {
        foreach (['journal_entry_lines', 'expenses', 'custodies', 'custody_expenses', 'payments', 'invoices', 'client_file_invoice_payments', 'supplier_payments', 'liabilities', 'stock_movements'] as $table) {
            if (DB::table($table)->where('cost_center_id', $this->id)->exists()) {
                return true;
            }
        }

        return DB::table('users')->where('default_cost_center_id', $this->id)->exists();
    }
}
