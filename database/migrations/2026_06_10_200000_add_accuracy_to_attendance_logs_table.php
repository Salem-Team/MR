<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_logs', 'check_in_accuracy')) {
                $table->unsignedInteger('check_in_accuracy')->nullable()->after('check_in_lng')->comment('GPS accuracy radius in meters at check-in');
            }
            if (! Schema::hasColumn('attendance_logs', 'check_out_accuracy')) {
                $table->unsignedInteger('check_out_accuracy')->nullable()->after('check_out_lng')->comment('GPS accuracy radius in meters at check-out');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            if (Schema::hasColumn('attendance_logs', 'check_in_accuracy')) {
                $table->dropColumn('check_in_accuracy');
            }
            if (Schema::hasColumn('attendance_logs', 'check_out_accuracy')) {
                $table->dropColumn('check_out_accuracy');
            }
        });
    }
};
