<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_file_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_file_id')->constrained('client_files')->onDelete('cascade');
            $table->string('invoice_number')->unique()->comment('رقم الفاتورة');
            $table->decimal('fees_total', 12, 2)->default(0)->comment('إجمالي الرسوم من مصروفات العهدة');
            $table->decimal('honorarium_total', 12, 2)->default(0)->comment('إجمالي الأتعاب (الربح)');
            $table->decimal('total_amount', 12, 2)->default(0)->comment('إجمالي الفاتورة = رسوم + أتعاب');
            $table->enum('status', ['draft', 'sent', 'paid', 'cancelled'])->default('draft');
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('client_file_id');
            $table->index('status');
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_file_invoices');
    }
};
