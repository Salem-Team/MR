<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_advance_postponements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_advance_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['salary_advance_request_id', 'year', 'month'], 'advance_postpone_month_unique');
        });

        Schema::table('salary_adjustment_requests', function (Blueprint $table) {
            $table->string('group_id', 36)->nullable()->index();
            $table->unsignedTinyInteger('original_month')->nullable();
            $table->unsignedSmallInteger('original_year')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('salary_adjustment_requests', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn(['group_id', 'original_month', 'original_year']);
        });
        Schema::dropIfExists('salary_advance_postponements');
    }
};
