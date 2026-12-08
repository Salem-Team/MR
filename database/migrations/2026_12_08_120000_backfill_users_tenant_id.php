<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // مع أكثر من مستأجر لا يمكن تخمين صاحب المستخدم
        if (DB::table('tenants')->count() === 1) {
            DB::table('users')->whereNull('tenant_id')->update(['tenant_id' => DB::table('tenants')->value('id')]);
        }
    }

    public function down(): void {}
};
