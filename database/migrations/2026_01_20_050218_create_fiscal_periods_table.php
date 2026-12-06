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
        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->string('period_name'); // January 2026
            $table->date('start_date');
            $table->date('end_date');
            $table->integer('fiscal_year');
            $table->integer('period_number'); // 1-12
            $table->enum('status', ['Open', 'Closed'])->default('Open');
            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->dateTime('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['fiscal_year', 'period_number']);
            $table->index(['status', 'fiscal_year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fiscal_periods');
    }
};
