<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** key => [name, color, probability, expected_days] بالترتيب */
    private const STAGES = [
        'fresh_lead' => ['عملاء جدد', 'primary', 5, 1],
        'follow_up' => ['متابعة', 'info', 10, 2],
        'no_answer' => ['لا يوجد رد', 'warning', 0, 3],
        'non_response' => ['عدم استجابة', 'warning', 0, 0],
        'expected_visit' => ['زيارة متوقعة', 'info', 40, 4],
        'visit_meeting' => ['زيارة / اجتماع', 'primary', 55, 3],
        'follow_after_meeting' => ['متابعة بعد الزيارة', 'info', 20, 3],
        'potential' => ['محتمل', 'primary', 25, 5],
        'reservation' => ['حجز', 'success', 85, 7],
        'done' => ['صفقة تمت', 'success', 100, 0],
        'cold_call' => ['روتيشن', 'secondary', 20, 3],
        'cancellation' => ['ملغي', 'error', 20, 3],
        'no_answer_fresh' => ['نو انسر فريش ليد', 'warning', 20, 3],
        'lost' => ['فقد', 'error', 0, 0],
    ];

    public function up(): void
    {
        Schema::create('lead_pipelines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('name', 100);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('lead_sub_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('lead_status_id')->constrained('lead_statuses')->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestamps();
        });

        // أعمدة بلا قيود FK عمدًا: إضافتها في SQLite تعيد بناء الجدول وقد تحذف السجلات التابعة؛ التحقق في التطبيق.
        Schema::table('lead_statuses', function (Blueprint $table) {
            $table->unsignedBigInteger('pipeline_id')->nullable()->index();
            $table->unsignedTinyInteger('probability')->default(0);
            $table->unsignedSmallInteger('expected_days')->default(0);
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedBigInteger('lead_sub_status_id')->nullable()->index();
        });

        // shortcut: تُزرع للمستأجرين الموجودين وقت الترحيل (مثل lead_statuses).
        foreach (DB::table('tenants')->pluck('id')->all() ?: [null] as $tenantId) {
            $now = ['created_at' => now(), 'updated_at' => now()];
            $pipelineId = DB::table('lead_pipelines')->insertGetId(['tenant_id' => $tenantId, 'name' => 'مبيعات', 'is_default' => true] + $now);
            DB::table('lead_statuses')->where('tenant_id', $tenantId)->update(['pipeline_id' => $pipelineId]);

            $order = 0;
            foreach (self::STAGES as $key => [$name, $color, $probability, $days]) {
                $values = ['sort_order' => ++$order, 'probability' => $probability, 'expected_days' => $days];
                $existing = DB::table('lead_statuses')->where('tenant_id', $tenantId)->where('key', $key);
                if ($existing->exists()) {
                    $existing->update($values);

                    continue;
                }
                DB::table('lead_statuses')->insert($values + $now + [
                    'tenant_id' => $tenantId, 'pipeline_id' => $pipelineId, 'key' => $key, 'name' => $name,
                    'color' => $color, 'is_default' => false, 'is_active' => true,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['lead_sub_status_id']);
            $table->dropColumn('lead_sub_status_id');
        });
        Schema::table('lead_statuses', function (Blueprint $table) {
            $table->dropIndex(['pipeline_id']);
            $table->dropColumn(['pipeline_id', 'probability', 'expected_days']);
        });
        Schema::dropIfExists('lead_sub_statuses');
        Schema::dropIfExists('lead_pipelines');
    }
};
