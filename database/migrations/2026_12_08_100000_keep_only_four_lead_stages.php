<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** المراحل المطلوبة فقط، بالترتيب */
    private const KEEP = ['follow_up', 'no_answer', 'done', 'lost'];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('lead_statuses')->distinct()->pluck('tenant_id') as $tenantId) {
                $stages = fn () => DB::table('lead_statuses')->where('tenant_id', $tenantId);
                $fallback = $stages()->where('key', 'follow_up')->value('id');
                $extra = $stages()->whereNotIn('key', self::KEEP)->pluck('id');

                // عملاء المراحل المحذوفة (بما فيهم المحذوفون مؤقتًا) ينتقلون إلى «متابعة»
                DB::table('clients')->whereIn('lead_status_id', $extra)
                    ->update(['lead_status_id' => $fallback, 'lead_sub_status_id' => null]);
                DB::table('lead_sub_statuses')->whereIn('lead_status_id', $extra)->delete();
                $stages()->whereIn('id', $extra)->delete();

                foreach (self::KEEP as $i => $key) {
                    $stages()->where('key', $key)->update(['sort_order' => $i + 1]);
                }
                if (! $stages()->where('is_default', true)->exists()) {
                    $stages()->where('key', 'follow_up')->update(['is_default' => true]);
                }
            }
        });
    }

    public function down(): void
    {
        // لا رجوع: المراحل المحذوفة لا تُستعاد
    }
};
