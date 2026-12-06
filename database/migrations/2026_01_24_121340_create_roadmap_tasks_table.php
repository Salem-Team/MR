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
        Schema::create('roadmap_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roadmap_id')->nullable()->constrained('roadmaps')->onDelete('cascade');
            $table->foreignId('phase_id')->nullable()->constrained('roadmap_phases')->onDelete('cascade');
            $table->foreignId('parent_task_id')->nullable()->constrained('roadmap_tasks')->onDelete('cascade');
            $table->foreignId('task_id')->nullable()->constrained('tasks')->onDelete('set null'); // ربط مع Task موجود
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('progress')->default(0); // Progress فردي 0-100
            $table->enum('status', ['todo', 'in_progress', 'review', 'completed', 'cancelled'])->default('todo');
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
            $table->integer('order')->default(0); // للترتيب
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->index('roadmap_id');
            $table->index('phase_id');
            $table->index('parent_task_id');
            $table->index('status');
            $table->index('priority');
            $table->index(['roadmap_id', 'order']);
            $table->index(['phase_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roadmap_tasks');
    }
};
