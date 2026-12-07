<?php

use App\Models\CrmOption;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('tenants')->pluck('id')->all() ?: [null] as $tenantId) {
            // الأولويات موجودة بالفعل؛ لا تُعد ما حذفه المستخدم منها
            foreach (array_diff(array_keys(CrmOption::DEFAULTS), ['priority']) as $type) {
                CrmOption::restoreDefaults($type, $tenantId);
            }
        }
    }

    public function down(): void
    {
        // بيانات فقط: لا حذف
    }
};
