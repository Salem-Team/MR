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
        Schema::create('kpi_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_id')->constrained('kpis')->onDelete('cascade');
            $table->string('name'); // اسم المرحلة (مثل: يناير 2026)
            $table->enum('period_type', ['day', 'week', 'month', 'quarter', 'year', 'custom'])->default('month');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('target_value', 15, 2); // القيمة المستهدفة لهذه المرحلة
            $table->integer('order')->default(0); // ترتيب المرحلة
            $table->timestamps();

            $table->index('kpi_id');
            $table->index(['start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kpi_periods');
    }
};
