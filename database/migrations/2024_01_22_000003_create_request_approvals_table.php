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
        Schema::create('request_approvals', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable'); // Polymorphic relation to different request types
            $table->enum('approval_level', ['hr', 'admin']);
            $table->enum('action', ['approved', 'rejected']);
            $table->foreignId('approved_by')->constrained('users')->onDelete('cascade');
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('approved_at');
            $table->timestamps();

            // Index for better performance (morphs already creates approvable index)
            $table->index(['approval_level', 'action']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('request_approvals');
    }
};
