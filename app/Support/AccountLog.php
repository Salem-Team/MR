<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Finance\ChartOfAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** سجل دليل الحسابات: من غيّر ماذا ومتى، بالقيمة قبل وبعد لكل حقل. */
class AccountLog
{
    public const ACTIONS = ['created' => 'إضافة', 'updated' => 'تعديل', 'deleted' => 'حذف', 'restored' => 'استعادة', 'analysis' => 'التحليلات'];

    public const FIELDS = [
        'account_code' => 'رقم الحساب', 'account_name' => 'اسم الحساب', 'account_type' => 'النوع', 'parent_account_id' => 'يتبع', 'branch_id' => 'الفرع',
        'opening_balance' => 'الرصيد الافتتاحي', 'is_active' => 'الحالة', 'cost_center_policy' => 'مركز التكلفة', 'analysis_type' => 'نوع التحليل',
        'activity_type' => 'نوع النشاط', 'activity_type_other' => 'اسم النشاط', 'statement_impact' => 'يظهر في', 'accepts_costs' => 'يقبل التكاليف', 'description' => 'الوصف',
    ];

    /** ما يُحفظ عند الإضافة؛ الباقي قيم تلقائية. */
    public const CREATED = ['account_code', 'account_name', 'account_type', 'parent_account_id', 'branch_id', 'opening_balance'];

    // shortcut: the export is built in memory, move to a queued export if one period needs more rows.
    public const MAX_EXPORT = 10000;

    public static function write(ChartOfAccount $account, string $action, ?array $old = null, ?array $new = null, ?string $note = null): void
    {
        $note ??= $account->logSource ?? self::ACTIONS[$action].' حساب';
        AuditLog::log(ChartOfAccount::class, $account->id, $action, auth()->id(), $old, $new, "{$note} ({$account->account_code} {$account->account_name})");
    }

    public static function query(): Builder
    {
        return AuditLog::where('model_type', ChartOfAccount::class)->whereIn('action', array_keys(self::ACTIONS))->latest('id');
    }

    /** @return Collection<int, array{id: int, action: string, action_label: string, user: string, at: string, account: string, note: string, changes: array}> */
    public static function present(Collection $logs): Collection
    {
        $values = $logs->flatMap(fn (AuditLog $log) => [$log->old_values ?? [], $log->new_values ?? []]);
        $names = self::names($values, $logs->pluck('model_id'));

        return $logs->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => self::ACTIONS[$log->action],
            'user' => $log->user_name ?? 'النظام',
            'at' => $log->created_at->format('Y-m-d H:i'),
            'account' => $names['parent_account_id'][$log->model_id] ?? '',
            'note' => (string) $log->description,
            'changes' => self::changes($log->old_values ?? [], $log->new_values ?? [], $names),
        ])->values();
    }

    /** سطر لكل حقل تغيّر، لملف Excel. */
    public static function table(Collection $logs): array
    {
        return self::present($logs)->flatMap(fn (array $log) => collect($log['changes'] ?: [['label' => '', 'old' => '', 'new' => '']])
            ->map(fn ($c) => [$log['at'], $log['user'], $log['action_label'], $log['account'], $log['note'], $c['label'], $c['old'], $c['new']]))->all();
    }

    /** الحقول التي اختلفت فقط، بمسمياتها. */
    public static function changes(array $old, array $new, ?array $names = null): array
    {
        $names ??= self::names(collect([$old, $new]));
        $changes = [];
        foreach (self::FIELDS as $field => $label) {
            if (! array_key_exists($field, $new)) {
                continue;
            }
            [$before, $after] = [self::text($field, $old[$field] ?? null, $names), self::text($field, $new[$field], $names)];
            if ($before !== $after) {
                $changes[] = ['label' => $label, 'old' => $before, 'new' => $after];
            }
        }

        return $changes;
    }

    private static function text(string $field, mixed $value, array $names): string
    {
        return match (true) {
            $value === null || $value === '' => '',
            isset($names[$field]) => $names[$field][$value] ?? "#{$value}",
            isset(ChartOfAccount::LABELS[$field]) => ChartOfAccount::LABELS[$field][is_bool($value) ? (int) $value : $value] ?? (string) $value,
            $field === 'opening_balance' => number_format((float) $value, 2),
            default => (string) $value,
        };
    }

    private static function names(Collection $values, ?Collection $accountIds = null): array
    {
        $accounts = $values->pluck('parent_account_id')->merge($accountIds ?? [])->filter()->unique();

        return [
            'parent_account_id' => ChartOfAccount::withTrashed()->whereIn('id', $accounts)->get(['id', 'account_code', 'account_name'])
                ->mapWithKeys(fn ($a) => [$a->id => "{$a->account_code} {$a->account_name}"])->all(),
            'branch_id' => Branch::whereIn('id', $values->pluck('branch_id')->filter()->unique())->pluck('name', 'id')->all(),
        ];
    }
}
