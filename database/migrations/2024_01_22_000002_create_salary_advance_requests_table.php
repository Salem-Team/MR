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
        Schema::create('salary_advance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->decimal('amount', 10, 2);
            $table->text('reason');
            $table->enum('repayment_type', ['single', 'installments'])->default('single');
            $table->integer('installment_months')->nullable(); // Number of months for repayment
            $table->decimal('monthly_deduction', 10, 2)->nullable(); // Amount to deduct monthly
            $table->date('expected_repayment_date')->nullable();
            $table->enum('status', [
                'pending_hr_review',
                'pending_admin_review',
                'approved',
                'rejected',
                'disbursed',
                'repaid',
            ])->default('pending_hr_review');
            $table->text('hr_notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('hr_reviewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('hr_reviewed_at')->nullable();
            $table->foreignId('admin_reviewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('admin_reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->date('disbursement_date')->nullable();
            $table->decimal('remaining_balance', 10, 2)->default(0);
            $table->string('attachment')->nullable(); // For supporting documents
            $table->timestamps();
            $table->softDeletes();

            // Indexes for better performance
            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('salary_advance_requests');
    }
};
