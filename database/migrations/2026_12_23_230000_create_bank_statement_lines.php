<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained()->cascadeOnDelete();
            $table->date('line_date');
            $table->string('description', 500)->nullable();
            $table->string('reference', 100)->nullable();
            // موجب = إيداع (مدين بحساب البنك) ، سالب = سحب
            $table->decimal('amount', 15, 2);
            // لا تُطابق حركة دفترية واحدة سطرين
            $table->unsignedBigInteger('journal_entry_line_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
    }
};
