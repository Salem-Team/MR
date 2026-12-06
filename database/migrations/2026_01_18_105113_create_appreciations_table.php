<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('award_type_id')->constrained('award_types')->onDelete('cascade');
            $table->string('award_name');
            $table->text('description')->nullable();
            $table->decimal('value', 10, 2)->default(0); // Monetary value
            $table->date('award_date');
            $table->foreignId('awarded_by')->constrained('users')->onDelete('cascade');
            $table->string('achievement')->nullable();
            $table->text('notes')->nullable();
            $table->string('certificate_path')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'award_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appreciations');
    }
};
