<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_schema', function (Blueprint $table) {
            $table->id();
            $table->string('late_deduction_type', 20)->default('per_occurrence'); // per_occurrence | per_minute
            $table->decimal('late_deduction_value', 10, 2)->default(10);
            $table->decimal('transport_allowance_default', 10, 2)->default(0);
            $table->decimal('misconduct_deduction_default', 10, 2)->default(0);
            $table->decimal('leave_deduction_daily_ratio', 8, 4)->default(0.0333); // 1/30 من الراتب
            $table->timestamps();
        });

        \Illuminate\Support\Facades\DB::table('payroll_schema')->insert([
            'late_deduction_type' => 'per_occurrence',
            'late_deduction_value' => 10,
            'transport_allowance_default' => 0,
            'misconduct_deduction_default' => 0,
            'leave_deduction_daily_ratio' => 0.0333,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_schema');
    }
};
