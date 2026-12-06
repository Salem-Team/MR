<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إصلاح ترقيم العملاء: تسلسل واحد على مستوى المستأجر (0، 1، 2…)
     * بعد migration per-branch التي أعادت الترقيم لكل فرع على حدة.
     */
    public function up(): void
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'sort_order')) {
            return;
        }

        $tenantKeys = DB::table('clients')
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('tenant_id');

        foreach ($tenantKeys as $tenantId) {
            $query = DB::table('clients')
                ->whereNull('deleted_at')
                ->orderBy('sort_order')
                ->orderBy('id');

            if ($tenantId === null) {
                $query->whereNull('tenant_id');
            } else {
                $query->where('tenant_id', $tenantId);
            }

            $ord = 0;
            foreach ($query->pluck('id') as $id) {
                DB::table('clients')->where('id', $id)->update(['sort_order' => $ord++]);
            }
        }
    }

    public function down(): void
    {
        // لا نعيد per-branch — البيانات التاريخية تعتمد على التسلسل العام.
    }
};
