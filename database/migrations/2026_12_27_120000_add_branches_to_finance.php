<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** فرع القيود وسطورها ومراكز التكلفة، ومشروع ومركز دفعة المورد. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $t) {
            $t->unsignedBigInteger('branch_id')->nullable()->index();
            $t->index(['reference_type', 'reference_id']);
        });
        Schema::table('journal_entry_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('branch_id')->nullable();
            // دفتر الأستاذ وتقارير الفرع تربط السطر بقيده: بدون القيد في الفهرس يصبح الربط تربيعياً
            $t->index(['branch_id', 'journal_entry_id']);
            $t->index(['account_id', 'journal_entry_id']);
        });
        Schema::table('cost_centers', fn (Blueprint $t) => $t->unsignedBigInteger('branch_id')->nullable()->index());
        Schema::table('supplier_payments', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->nullable()->index();
            $t->unsignedBigInteger('cost_center_id')->nullable()->index();
        });

        Schema::table('liabilities', fn (Blueprint $t) => $t->unsignedBigInteger('cost_center_id')->nullable()->index());

        $this->backfill();

        // من يرى المالية اليوم يظل يرى كل الفروع، ومدير الفرع فرعه فقط
        PermissionRegistryService::syncDefinitionsToPermissions();
        $id = Permission::withoutGlobalScopes()->where('slug', 'finance.branches.view_all')->value('id');
        foreach (Role::withoutGlobalScopes()->where('slug', '!=', 'branch_manager')->get() as $role) {
            if ($role->slug === 'superadmin' || $role->permissions()->where('permissions.slug', 'like', 'finance.%')->exists()) {
                $role->permissions()->syncWithoutDetaching([$id]);
            }
        }
        $direct = DB::table('user_permission_overrides as o')->join('permissions as p', 'p.id', '=', 'o.permission_id')
            ->where('o.granted', true)->where('p.slug', 'like', 'finance.%')->select('o.user_id', 'o.tenant_id')->distinct()->get();
        foreach ($direct as $row) {
            DB::table('user_permission_overrides')->updateOrInsert(['user_id' => $row->user_id, 'permission_id' => $id], ['granted' => true, 'tenant_id' => $row->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
        }
        PermissionRegistryService::forgetPermissionCaches();
        RbacCacheService::bumpVersion();
    }

    /** نفس ترتيب FinanceBranch: المركز، ثم المستند، ثم منشئ القيد؛ وسطر الخزينة بفرعها. */
    private function backfill(): void
    {
        $one = fn (string $sql) => DB::raw("($sql)");
        DB::table('cost_centers')->whereNotNull('project_id')->update(['branch_id' => $one('select p.branch_id from projects p where p.id = cost_centers.project_id')]);

        $entries = fn () => DB::table('journal_entries')->whereNull('branch_id');
        $entries()->update(['branch_id' => $one('select max(c.branch_id) from journal_entry_lines l join cost_centers c on c.id = l.cost_center_id where l.journal_entry_id = journal_entries.id')]);
        foreach (['invoice' => 'invoices', 'payment' => 'payments'] as $type => $table) {
            $entries()->where('reference_type', $type)->update(['branch_id' => $one("select c.branch_id from $table d join clients c on c.id = d.client_id where d.id = journal_entries.reference_id")]);
        }
        $entries()->where('reference_type', 'salary')->update(['branch_id' => $one('select u.branch_id from salaries d join users u on u.id = d.user_id where d.id = journal_entries.reference_id')]);
        $entries()->where('reference_type', \App\Models\Custody::class)->update(['branch_id' => $one('select coalesce(d.branch_id, u.branch_id) from custodies d left join users u on u.id = d.employee_id where d.id = journal_entries.reference_id')]);
        $entries()->where(fn ($q) => $q->whereNull('reference_type')->orWhere('reference_type', '!=', 'journal_entry_reversal'))
            ->update(['branch_id' => $one('select u.branch_id from users u where u.id = journal_entries.created_by')]);

        // العكس على فرع الأصل. MySQL لا يقرأ الجدول الذي يعدّله إلا من جدول مشتق
        $entries()->where('reference_type', 'journal_entry_reversal')
            ->update(['branch_id' => $one('select o.branch_id from (select id, branch_id from journal_entries) o where o.id = journal_entries.reference_id')]);

        // shortcut: مرور واحد على كل السطور؛ يُقسَّم على دفعات لو تجاوزت ملايين
        DB::table('journal_entry_lines')->update(['branch_id' => $one('select coalesce(
            (select case when count(distinct coalesce(b.branch_id, 0)) = 1 then max(b.branch_id) end from bank_accounts b where b.account_id = journal_entry_lines.account_id and b.deleted_at is null),
            (select c.branch_id from cost_centers c where c.id = journal_entry_lines.cost_center_id),
            (select e.branch_id from journal_entries e where e.id = journal_entry_lines.journal_entry_id))')]);
    }

    public function down(): void
    {
        Schema::table('supplier_payments', function (Blueprint $t) {
            $t->dropIndex(['project_id']);
            $t->dropIndex(['cost_center_id']);
            $t->dropColumn(['project_id', 'cost_center_id']);
        });
        Schema::table('journal_entry_lines', function (Blueprint $t) {
            $t->dropIndex(['branch_id', 'journal_entry_id']);
            $t->dropIndex(['account_id', 'journal_entry_id']);
            $t->dropColumn('branch_id');
        });
        foreach (['cost_centers' => 'branch_id', 'journal_entries' => 'branch_id', 'liabilities' => 'cost_center_id'] as $table => $column) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->dropIndex([$column]);
                $t->dropColumn($column);
            });
        }
        Schema::table('journal_entries', fn (Blueprint $t) => $t->dropIndex(['reference_type', 'reference_id']));
    }
};
