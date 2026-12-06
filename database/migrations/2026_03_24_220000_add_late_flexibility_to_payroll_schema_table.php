<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_schema', function (Blueprint $table): void {
            if (! Schema::hasColumn('payroll_schema', 'late_grace_minutes')) {
                $table->unsignedInteger('late_grace_minutes')->default(0)->after('late_deduction_value');
            }
            if (! Schema::hasColumn('payroll_schema', 'late_strict_mode')) {
                $table->boolean('late_strict_mode')->default(false)->after('late_grace_minutes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payroll_schema', function (Blueprint $table): void {
            if (Schema::hasColumn('payroll_schema', 'late_strict_mode')) {
                $table->dropColumn('late_strict_mode');
            }
            if (Schema::hasColumn('payroll_schema', 'late_grace_minutes')) {
                $table->dropColumn('late_grace_minutes');
            }
        });
    }
};
