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
        Schema::create('roadmap_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roadmap_id')->constrained('roadmaps')->onDelete('cascade');
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('target_date'); // موعد المرحلة
            $table->unsignedTinyInteger('progress')->default(0); // 0-100
            $table->enum('status', ['pending', 'in_progress', 'completed', 'cancelled'])->default('pending');
            $table->integer('order')->default(0); // للترتيب
            $table->timestamps();

            $table->index('roadmap_id');
            $table->index('status');
            $table->index(['roadmap_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roadmap_phases');
    }
};
