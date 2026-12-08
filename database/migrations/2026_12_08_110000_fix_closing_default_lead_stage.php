<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** مرحلة إغلاق (خسارة/مكتملة) لا تكون افتراضية للعميل الجديد: ننقل العلامة إلى «متابعة» */
    public function up(): void
    {
        $bad = DB::table('lead_statuses')->where('is_default', true)->whereIn('key', ['done', 'lost'])->get(['id', 'tenant_id']);

        foreach ($bad as $stage) {
            $followUp = DB::table('lead_statuses')->where('tenant_id', $stage->tenant_id)->where('key', 'follow_up')->where('is_active', true);
            if ($followUp->update(['is_default' => true])) {
                DB::table('lead_statuses')->where('id', $stage->id)->update(['is_default' => false]);
            }
        }
    }

    public function down(): void {}
};
