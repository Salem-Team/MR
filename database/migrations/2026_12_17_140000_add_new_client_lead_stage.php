<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** مرحلة «عميل جديد» تصبح الافتراضية وأول القائمة؛ العملاء الحاليون لا يتغيرون. */
    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('lead_statuses')->distinct()->pluck('tenant_id') as $tenantId) {
                $stages = fn () => DB::table('lead_statuses')->where('tenant_id', $tenantId);
                $pipelineId = DB::table('lead_pipelines')->where('tenant_id', $tenantId)->where('is_default', true)->value('id');

                $stages()->update(['is_default' => false]);
                $stages()->increment('sort_order');

                $values = ['name' => 'عميل جديد', 'sort_order' => 1, 'is_default' => true, 'is_active' => true, 'updated_at' => now()];
                if ($stages()->where('key', 'new')->exists()) {
                    $stages()->where('key', 'new')->update($values);

                    continue;
                }
                DB::table('lead_statuses')->insert($values + [
                    'tenant_id' => $tenantId, 'pipeline_id' => $pipelineId, 'key' => 'new',
                    'color' => 'primary', 'created_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // لا رجوع: قد يكون عملاء انتقلوا إلى المرحلة
    }
};
