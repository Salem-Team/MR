<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            // المصروفات القائمة محسوبة على العهدة بالفعل فتُعتبر معتمدة
            $table->string('status', 20)->default('approved')->index();
            $table->string('rejection_reason', 1000)->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'rejection_reason', 'approved_by', 'approved_at', 'journal_entry_id']);
        });
    }
};
