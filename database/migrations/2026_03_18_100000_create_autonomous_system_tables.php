<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autonomous_system_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('category', 64)->index(); // api, database, memory, frontend_errors, backend_errors
            $table->string('name', 128)->index();
            $table->decimal('value', 18, 4)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('measured_at')->index();
            $table->timestamps();
        });

        Schema::create('autonomous_system_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('severity', 32)->index(); // info, warning, critical, security
            $table->string('category', 64)->index(); // error_detection, security, accounting, performance
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('context')->nullable();
            $table->string('status', 32)->default('open')->index(); // open, acknowledged, resolved
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('autonomous_system_insights', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64)->index(); // usage_pattern, trend, recommendation
            $table->string('module', 64)->nullable()->index();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->json('data')->nullable();
            $table->string('priority', 32)->default('normal'); // low, normal, high
            $table->timestamp('generated_at')->index();
            $table->timestamps();
        });

        Schema::create('autonomous_system_repair_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 64)->index(); // fix_applied, rollback, skipped
            $table->string('target_type', 128)->nullable(); // migration, config, cache
            $table->string('target_id', 128)->nullable();
            $table->text('description')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->boolean('success')->default(true);
            $table->foreignId('triggered_by_alert_id')->nullable()->constrained('autonomous_system_alerts')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('autonomous_system_config', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128)->unique();
            $table->text('value')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('autonomous_system_repair_logs');
        Schema::dropIfExists('autonomous_system_insights');
        Schema::dropIfExists('autonomous_system_alerts');
        Schema::dropIfExists('autonomous_system_metrics');
        Schema::dropIfExists('autonomous_system_config');
    }
};
