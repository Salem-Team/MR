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
        Schema::create('short_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->integer('duration_minutes')->nullable(); // For flexible duration tracking
            $table->enum('type', ['half_day', 'early_leave', 'late_arrival', 'other'])->default('other');
            $table->text('reason');
            $table->enum('status', [
                'pending_hr_review',
                'pending_admin_review',
                'approved',
                'rejected',
            ])->default('pending_hr_review');
            $table->text('hr_notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('hr_reviewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('hr_reviewed_at')->nullable();
            $table->foreignId('admin_reviewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('admin_reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('attachment')->nullable(); // For supporting documents
            $table->timestamps();
            $table->softDeletes();

            // Indexes for better performance
            $table->index(['user_id', 'date']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('short_leave_requests');
    }
};
