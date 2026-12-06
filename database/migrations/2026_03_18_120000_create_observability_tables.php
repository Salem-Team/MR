<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Observability: centralized error log, system alerts, and metrics snapshot storage.
     */
    public function up(): void
    {
        Schema::create('observability_error_logs', function (Blueprint $table) {
            $table->id();
            $table->string('error_type', 128)->index();
            $table->string('severity', 32)->default('error')->index();
            $table->text('message');
            $table->text('stack_trace')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('route', 512)->nullable()->index();
            $table->string('method', 16)->nullable();
            $table->json('request_data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->boolean('resolved')->default(false)->index();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('observability_system_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64)->index();
            $table->string('severity', 32)->default('warning')->index();
            $table->string('title');
            $table->text('message')->nullable();
            $table->json('context')->nullable();
            $table->boolean('acknowledged')->default(false)->index();
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamps();
        });

        Schema::create('observability_metrics_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('metric_key', 128)->index();
            $table->decimal('value', 18, 4);
            $table->string('unit', 32)->nullable();
            $table->json('tags')->nullable();
            $table->timestamp('measured_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observability_metrics_snapshots');
        Schema::dropIfExists('observability_system_alerts');
        Schema::dropIfExists('observability_error_logs');
    }
};
