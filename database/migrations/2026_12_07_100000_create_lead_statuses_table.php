<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = [
        'follow_up' => ['متابعة', 'info', 1],
        'done' => ['صفقة مكتملة', 'success', 2],
        'lost' => ['خسارة', 'error', 3],
        'no_answer' => ['لم يرد', 'warning', 4],
    ];

    public function up(): void
    {
        Schema::create('lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('key', 50);
            $table->string('name');
            $table->string('color', 30)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
        });

        // shortcut: الحالات الأربع تُزرع لكل مستأجر موجود وقت الترحيل؛ مستأجر جديد لاحقاً يحتاج إنشاءها يدوياً.
        $tenantIds = DB::table('tenants')->pluck('id')->all() ?: [null];
        foreach ($tenantIds as $tenantId) {
            foreach (self::DEFAULTS as $key => [$name, $color, $order]) {
                DB::table('lead_statuses')->insert([
                    'tenant_id' => $tenantId, 'key' => $key, 'name' => $name, 'color' => $color,
                    'sort_order' => $order, 'is_default' => $key === 'follow_up', 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_statuses');
    }
};
