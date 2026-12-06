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
        Schema::create('roadmap_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roadmap_task_id')->constrained('roadmap_tasks')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->onDelete('set null');
            $table->enum('role', ['primary', 'secondary'])->default('primary'); // primary = مسؤول رئيسي، secondary = مساعد
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamps();

            $table->unique(['roadmap_task_id', 'user_id']); // نفس الشخص لا يمكن أن يكون assignee مرتين
            $table->index('roadmap_task_id');
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roadmap_task_assignees');
    }
};
