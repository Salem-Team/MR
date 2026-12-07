<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = [
        // قيم المصدر الثلاث الأولى هي المخزنة حاليًا على العملاء — لا تغيّرها
        'lead_source' => ['علاقات', 'سوشيال ميديا', 'حملة', 'الموقع الإلكتروني', 'أخرى'],
        'loss_reason' => ['السعر مرتفع', 'اختار منافسًا', 'لا توجد ميزانية', 'تأجيل المشروع', 'لا يوجد رد'],
        'activity_type' => ['مكالمة', 'واتساب', 'بريد إلكتروني', 'زيارة'],
        'meeting_type' => ['اجتماع تعريفي', 'معاينة موقع', 'مراجعة تصميم', 'مناقشة عرض سعر'],
        'priority' => ['منخفضة', 'متوسطة', 'عالية', 'عاجلة'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('crm_options')) {
            Schema::create('crm_options', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->string('type', 30);
                $table->string('name', 50);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'type', 'name']);
            });
        }
        if (! Schema::hasColumn('clients', 'priority')) {
            Schema::table('clients', fn (Blueprint $table) => $table->string('priority', 50)->nullable());
        }
        if (! Schema::hasColumn('calendar_events', 'meeting_type')) {
            Schema::table('calendar_events', fn (Blueprint $table) => $table->string('meeting_type', 50)->nullable());
        }

        // shortcut: تُزرع لكل مستأجر موجود وقت الترحيل (مثل lead_statuses)؛ مستأجر جديد يضيفها من صفحة الإعدادات.
        $tenantIds = DB::table('tenants')->pluck('id')->all() ?: [null];
        foreach ($tenantIds as $tenantId) {
            $defaults = self::DEFAULTS;
            // أي مصدر مخزن بالفعل على العملاء يظل متاحًا للاختيار
            $used = DB::table('clients')->where('tenant_id', $tenantId)->whereNotNull('source')->where('source', '!=', '')->distinct()->pluck('source')->all();
            $defaults['lead_source'] = array_unique([...$defaults['lead_source'], ...$used]);

            foreach ($defaults as $type => $names) {
                foreach (array_values($names) as $i => $name) {
                    $key = ['tenant_id' => $tenantId, 'type' => $type, 'name' => $name];
                    if (! DB::table('crm_options')->where($key)->exists()) {
                        DB::table('crm_options')->insert($key + ['sort_order' => $i + 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('calendar_events', fn (Blueprint $table) => $table->dropColumn('meeting_type'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('priority'));
        Schema::dropIfExists('crm_options');
    }
};
