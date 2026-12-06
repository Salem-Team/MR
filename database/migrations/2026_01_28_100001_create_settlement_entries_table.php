<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * حركات التسوية: أتعاب + رسوم - الدفعة → الرصيد (محسوب عند العرض)
     */
    public function up(): void
    {
        Schema::create('settlement_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_file_id')->constrained('client_files')->onDelete('cascade');
            $table->date('entry_date')->comment('التاريخ');
            $table->string('description')->comment('بيان الاعمال');
            $table->decimal('fees', 15, 2)->default(0)->comment('اتعاب');
            $table->decimal('charges', 15, 2)->default(0)->comment('رسوم');
            $table->decimal('payment', 15, 2)->default(0)->comment('الدفعات');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();

            $table->index(['client_file_id', 'entry_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settlement_entries');
    }
};
