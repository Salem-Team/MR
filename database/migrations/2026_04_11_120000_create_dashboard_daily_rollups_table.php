<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dashboard_daily_rollups')) {
            return;
        }

        Schema::create('dashboard_daily_rollups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(0)->index();
            /** 0 = tenant-wide aggregate (not tied to a single client row) */
            $table->unsignedBigInteger('client_id')->default(0);
            $table->date('stat_date')->index();
            $table->unsignedInteger('invoices_created_count')->default(0);
            $table->decimal('invoices_created_total', 20, 4)->default(0);
            $table->decimal('payments_completed_sum', 20, 4)->default(0);
            $table->timestamp('computed_at')->nullable();
            $table->unique(['tenant_id', 'client_id', 'stat_date'], 'dashboard_daily_rollups_tenant_client_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_daily_rollups');
    }
};
