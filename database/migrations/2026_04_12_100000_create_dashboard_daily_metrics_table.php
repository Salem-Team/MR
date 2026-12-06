<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dashboard_daily_metrics')) {
            return;
        }

        Schema::create('dashboard_daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            /** Calendar day (tenant-local aggregation; stored as UTC date in DB). */
            $table->date('stat_date')->index();
            /** Signed to allow incremental decrements without unsigned underflow. */
            $table->integer('tasks_completed_count')->default(0);
            /** Invoices created that day (count) — weekly “orders” bars. */
            $table->integer('invoices_created_count')->default(0);
            /** Σ invoice.total for invoices created that day. */
            $table->decimal('invoices_total', 20, 4)->default(0);
            /** Σ completed payment amounts with payment_date that day. */
            $table->decimal('payments_total', 20, 4)->default(0);
            /** Cash-basis revenue (mirrors payments_total after payment). */
            $table->decimal('revenue_sum', 20, 4)->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'stat_date']);
            $table->index(['tenant_id', 'stat_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_daily_metrics');
    }
};
