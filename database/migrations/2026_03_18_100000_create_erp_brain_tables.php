<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Health snapshots: system health over time (API, DB, errors, slow queries)
        Schema::create('erp_brain_health_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('healthy'); // healthy, degraded, critical
            $table->unsignedInteger('api_requests_1h')->default(0);
            $table->unsignedInteger('api_errors_1h')->default(0);
            $table->unsignedInteger('slow_queries_1h')->default(0);
            $table->decimal('avg_response_ms', 10, 2)->nullable();
            $table->decimal('db_connection_time_ms', 10, 2)->nullable();
            $table->json('checks')->nullable(); // { "database": true, "cache": true, "storage": true }
            $table->json('meta')->nullable();
            $table->timestamp('measured_at');
            $table->timestamps();
        });
        Schema::table('erp_brain_health_snapshots', function (Blueprint $table) {
            $table->index('measured_at');
            $table->index('status');
        });

        // Alerts: issues detected by the brain (errors, financial anomalies, performance, security)
        Schema::create('erp_brain_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('severity', 20); // info, warning, error, critical
            $table->string('category', 64); // system, financial, performance, security, data_integrity, module
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('source', 64)->nullable(); // e.g. SystemHealthMonitor, AccountingIntelligence
            $table->json('context')->nullable();
            $table->string('action_url', 512)->nullable();
            $table->boolean('resolved')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamps();
        });
        Schema::table('erp_brain_alerts', function (Blueprint $table) {
            $table->index(['resolved', 'created_at']);
            $table->index('category');
            $table->index('severity');
        });

        // Audit runs: results of module/accounting/data-integrity audits
        Schema::create('erp_brain_audit_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64); // module_audit, accounting, data_integrity, full
            $table->string('status', 20)->default('running'); // running, completed, failed
            $table->unsignedInteger('checks_passed')->default(0);
            $table->unsignedInteger('checks_failed')->default(0);
            $table->unsignedInteger('issues_fixed')->default(0);
            $table->json('results')->nullable();
            $table->json('errors')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::table('erp_brain_audit_runs', function (Blueprint $table) {
            $table->index(['type', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_brain_audit_runs');
        Schema::dropIfExists('erp_brain_alerts');
        Schema::dropIfExists('erp_brain_health_snapshots');
    }
};
