<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_sites', fn (Blueprint $table) => $table->unsignedBigInteger('project_id')->nullable()->index());
        // unique: جلسة الحضور تُحتسب على المشروع مرة واحدة
        Schema::table('timesheets', fn (Blueprint $table) => $table->unsignedBigInteger('attendance_log_id')->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('timesheets', function (Blueprint $table) {
            $table->dropUnique(['attendance_log_id']);
            $table->dropColumn('attendance_log_id');
        });
        Schema::table('work_sites', function (Blueprint $table) {
            $table->dropIndex(['project_id']);
            $table->dropColumn('project_id');
        });
    }
};
