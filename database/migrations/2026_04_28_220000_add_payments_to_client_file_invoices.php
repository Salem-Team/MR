<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add paid_amount to invoices for quick balance lookups
        Schema::table('client_file_invoices', function (Blueprint $table) {
            $table->decimal('paid_amount', 12, 2)->default(0)->after('total_amount')
                ->comment('إجمالي المبالغ المحصّلة على هذه الفاتورة');
        });

        // Payment transactions log
        Schema::create('client_file_invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_file_invoice_id')
                ->constrained('client_file_invoices')
                ->onDelete('cascade');
            $table->foreignId('client_file_id')
                ->constrained('client_files')
                ->onDelete('cascade');
            $table->string('payment_number')->unique()->comment('رقم الدفعة');
            $table->decimal('amount', 12, 2)->comment('مبلغ الدفعة');
            $table->date('payment_date');
            $table->enum('payment_method', ['cash', 'bank_transfer', 'cheque', 'online', 'other'])
                ->default('cash');
            $table->string('reference_number')->nullable()->comment('رقم مرجعي / شيك / تحويل');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable()
                ->comment('قيد محاسبي مرتبط بهذه الدفعة');
            $table->timestamps();
            $table->softDeletes();

            $table->index('client_file_invoice_id');
            $table->index('client_file_id');
            $table->index('payment_date');
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_file_invoice_payments');
        Schema::table('client_file_invoices', function (Blueprint $table) {
            $table->dropColumn('paid_amount');
        });
    }
};
