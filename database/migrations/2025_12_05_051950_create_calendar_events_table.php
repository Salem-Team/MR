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
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('type', ['meeting', 'project', 'task', 'reminder', 'holiday', 'other'])->default('meeting');
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->string('color')->default('#997B1B'); // For calendar display
            $table->boolean('all_day')->default(false);
            $table->string('location')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null'); // Event creator/owner
            $table->json('attendees')->nullable(); // Array of user IDs
            $table->text('notes')->nullable();
            $table->boolean('is_recurring')->default(false);
            $table->string('recurrence_pattern')->nullable(); // daily, weekly, monthly, yearly
            $table->date('recurrence_end_date')->nullable();
            $table->boolean('is_public')->default(true); // Public events visible to all
            $table->timestamps();
            $table->softDeletes();

            $table->index(['start_date', 'end_date']);
            $table->index(['user_id', 'start_date']);
            $table->index('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
