<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('unit_type')->nullable();
            $table->string('unit_location')->nullable();
            $table->string('unit_finishing')->nullable();
            // نص حر قد يطول («173+100»، «120 صافي»...)
            $table->text('unit_area')->nullable();
        });

        // يضيف الناقص فقط من مصادر العملاء
        foreach (DB::table('tenants')->pluck('id')->all() ?: [null] as $tenantId) {
            $query = fn () => DB::table('crm_options')->where('tenant_id', $tenantId)->where('type', 'lead_source');
            $order = (int) $query()->max('sort_order');
            foreach (['واتساب', 'إنستغرام', 'مكالمة'] as $name) {
                if (! $query()->where('name', $name)->exists()) {
                    DB::table('crm_options')->insert([
                        'tenant_id' => $tenantId, 'type' => 'lead_source', 'name' => $name, 'sort_order' => ++$order,
                        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['unit_type', 'unit_location', 'unit_finishing', 'unit_area']));
    }
};
