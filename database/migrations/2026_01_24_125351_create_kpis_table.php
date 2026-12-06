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
        Schema::create('kpis', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // اسم KPI
            $table->text('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->onDelete('cascade');
            $table->enum('calculation_type', ['dynamic', 'manual'])->default('dynamic'); // نوع الحساب
            $table->json('calculation_rule')->nullable(); // قاعدة الحساب (مثل: task_completion_percentage)
            $table->decimal('target_value', 15, 2); // القيمة المستهدفة
            $table->string('unit')->default('percentage'); // وحدة القياس: percentage, number, currency, etc.
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index('department_id');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kpis');
    }
};
