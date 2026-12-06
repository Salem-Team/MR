<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إعادة ترقيم العملاء لكل فرع على حدة (0، 1، 2…) بدل تسلسل واحد على مستوى النظام.
     */
    public function up(): void
    {
        if (Schema::hasTable('clients') && Schema::hasColumn('clients', 'sort_order')) {
            $groups = DB::table('clients')
                ->whereNull('deleted_at')
                ->select('tenant_id', 'branch_id')
                ->distinct()
                ->get();

            foreach ($groups as $group) {
                $query = DB::table('clients')
                    ->whereNull('deleted_at')
                    ->orderBy('sort_order')
                    ->orderBy('id');

                if ($group->tenant_id === null) {
                    $query->whereNull('tenant_id');
                } else {
                    $query->where('tenant_id', $group->tenant_id);
                }

                if ($group->branch_id === null) {
                    $query->whereNull('branch_id');
                } else {
                    $query->where('branch_id', $group->branch_id);
                }

                $ord = 0;
                foreach ($query->pluck('id') as $id) {
                    DB::table('clients')->where('id', $id)->update(['sort_order' => $ord++]);
                }
            }
        }

        if (Schema::hasTable('clients') && Schema::hasColumn('clients', 'branch_id')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->dropIndex(['sort_order', 'id']);
                $table->index(['branch_id', 'sort_order', 'id']);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'branch_id')) {
            return;
        }

        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'sort_order', 'id']);
            $table->index(['sort_order', 'id']);
        });

        $tenantKeys = DB::table('clients')->whereNull('deleted_at')->distinct()->pluck('tenant_id');
        foreach ($tenantKeys as $tenantId) {
            $query = DB::table('clients')->whereNull('deleted_at')->orderBy('sort_order')->orderBy('id');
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
};
