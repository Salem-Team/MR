<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_ar')->nullable();
            $table->string('shift_type')->default('regular'); // regular, night, flexible, split
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('duration_minutes')->default(480); // 8 hours default
            $table->time('break_start_time')->nullable();
            $table->time('break_end_time')->nullable();
            $table->integer('break_duration_minutes')->default(60);
            $table->json('working_days')->nullable(); // [1,2,3,4,5] for Mon-Fri
            $table->string('color')->default('#3B82F6');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
