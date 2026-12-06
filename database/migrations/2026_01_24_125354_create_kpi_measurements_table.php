<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('kpi_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_id')->constrained('kpis')->onDelete('cascade');
            $table->foreignId('kpi_period_id')->nullable()->constrained('kpi_periods')->onDelete('set null');
            $table->decimal('measured_value', 15, 2); // القيمة المقاسة
            $table->date('measured_at'); // تاريخ القياس
            $table->enum('calculation_method', ['auto', 'manual'])->default('auto'); // طريقة الحساب
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();

            $table->index('kpi_id');
            $table->index('kpi_period_id');
            $table->index('measured_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kpi_measurements');
    }
};
