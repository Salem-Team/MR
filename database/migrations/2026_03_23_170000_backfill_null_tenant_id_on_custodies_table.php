<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rows with null tenant_id are invisible to scoped users → 404 on /custodies/{id} and empty lists.
     */
    public function up(): void
    {
        if (! Schema::hasTable('custodies') || ! Schema::hasColumn('custodies', 'tenant_id')) {
            return;
        }
        if (! Schema::hasTable('tenants')) {
            return;
        }
        $defaultId = DB::table('tenants')->orderBy('id')->value('id');
        if (! $defaultId) {
            return;
        }
        DB::table('custodies')->whereNull('tenant_id')->update(['tenant_id' => $defaultId]);
    }

    public function down(): void
    {
        // عمداً غير قابل للعكس الآمن — البيانات المُحدَّثة لا تُعاد لـ null
    }
};
