<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prevents duplicate payment rows from double-submit / retries with the same idempotency key per tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'idempotency_key')) {
                $table->string('idempotency_key', 128)->nullable()->after('notes');
            }
        });

        try {
            Schema::table('payments', function (Blueprint $table) {
                $table->unique(['tenant_id', 'idempotency_key'], 'payments_tenant_id_idempotency_key_unique');
            });
        } catch (\Throwable) {
            // Index may already exist (partial re-run / parallel deploy).
        }
    }

    public function down(): void
    {
        try {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropUnique('payments_tenant_id_idempotency_key_unique');
            });
        } catch (\Throwable) {
        }

        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'idempotency_key')) {
                $table->dropColumn('idempotency_key');
            }
        });
    }
};
