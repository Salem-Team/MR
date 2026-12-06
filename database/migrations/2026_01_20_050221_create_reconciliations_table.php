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
        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->enum('reconciliation_type', [
                'Bank',
                'Customer',
                'Vendor',
                'Account',
            ]);
            $table->date('reconciliation_date');
            $table->string('entity_type')->nullable(); // App\Models\BankAccount, App\Models\Client, etc.
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->foreignId('account_id')
                ->nullable()
                ->constrained('chart_of_accounts')
                ->onDelete('set null');
            $table->decimal('system_balance', 15, 2);
            $table->decimal('actual_balance', 15, 2);
            $table->decimal('difference', 15, 2);
            $table->enum('status', [
                'Pending',
                'Reconciled',
                'Adjustments Needed',
            ])->default('Pending');
            $table->foreignId('reconciled_by')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null');
            $table->dateTime('reconciled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['reconciliation_date', 'status']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reconciliations');
    }
};
