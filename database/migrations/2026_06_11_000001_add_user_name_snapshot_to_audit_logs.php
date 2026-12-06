<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * user_id في audit_logs عليه FK بـ ON DELETE SET NULL — حذف المستخدم يمحو هوية الفاعل
 * من كل سجلاته التاريخية. اللقطة تحفظ الاسم وقت الحدث فيبقى السجل مقروءاً للأبد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('user_name')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropColumn('user_name');
        });
    }
};
