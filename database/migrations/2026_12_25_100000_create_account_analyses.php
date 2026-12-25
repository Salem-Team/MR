<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** تحليل الحساب على مستويين: عام (parent_id فارغ) وتحته خاص. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_analyses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('account_analyses')->cascadeOnDelete();
            $table->string('name', 150);
            $table->timestamps();
        });
        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->foreignId('analysis_id')->nullable()->constrained('account_analyses')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entry_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('analysis_id'));
        Schema::dropIfExists('account_analyses');
    }
};
