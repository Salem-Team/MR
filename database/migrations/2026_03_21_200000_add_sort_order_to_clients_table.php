<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ترتيب عرض العملاء؛ يُعاد ضبطه تلقائياً بعد الحذف ليبقى متسلسلاً بدون فراغات.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('id');
            $table->index(['sort_order', 'id']);
        });

        $tenantKeys = DB::table('clients')->whereNull('deleted_at')->distinct()->pluck('tenant_id');
        foreach ($tenantKeys as $tenantId) {
            $q = DB::table('clients')->whereNull('deleted_at')->orderBy('id');
            if ($tenantId === null) {
                $q->whereNull('tenant_id');
            } else {
                $q->where('tenant_id', $tenantId);
            }
            $i = 0;
            foreach ($q->pluck('id') as $id) {
                DB::table('clients')->where('id', $id)->update(['sort_order' => $i++]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['sort_order', 'id']);
            $table->dropColumn('sort_order');
        });
    }
};
