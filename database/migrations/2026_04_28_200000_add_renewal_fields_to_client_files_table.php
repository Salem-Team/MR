<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_files', function (Blueprint $table) {
            $table->date('renewal_date')->nullable()->after('honorarium_notes')
                ->comment('تاريخ تجديد الملف');
            $table->string('renewal_title')->nullable()->after('renewal_date')
                ->comment('عنوان التذكير في التقويم');
            $table->text('renewal_notes')->nullable()->after('renewal_title')
                ->comment('ملاحظات التجديد');
            $table->unsignedBigInteger('renewal_calendar_event_id')->nullable()->after('renewal_notes')
                ->comment('معرّف حدث التقويم المرتبط');
            $table->timestamp('renewal_week_before_notified_at')->nullable()->after('renewal_calendar_event_id')
                ->comment('وقت إرسال إشعار «قبل أسبوع»');
            $table->timestamp('renewal_due_notified_at')->nullable()->after('renewal_week_before_notified_at')
                ->comment('وقت إرسال إشعار «يوم الاستحقاق»');
            $table->index('renewal_date');
        });
    }

    public function down(): void
    {
        Schema::table('client_files', function (Blueprint $table) {
            $table->dropIndex(['renewal_date']);
            $table->dropColumn([
                'renewal_date', 'renewal_title', 'renewal_notes',
                'renewal_calendar_event_id',
                'renewal_week_before_notified_at',
                'renewal_due_notified_at',
            ]);
        });
    }
};
