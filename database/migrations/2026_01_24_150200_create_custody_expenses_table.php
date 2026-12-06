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
        Schema::create('custody_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_id')->constrained('custodies')->onDelete('cascade');
            $table->decimal('amount', 15, 2); // المبلغ
            $table->string('description'); // الوصف
            $table->date('expense_date'); // تاريخ المصروف
            $table->foreignId('client_id')->nullable()->constrained('clients')->onDelete('set null'); // مرتبط بعميل
            $table->foreignId('task_id')->nullable()->constrained('tasks')->onDelete('set null'); // مرتبط بمهمة
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index('custody_id');
            $table->index('expense_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custody_expenses');
    }
};
