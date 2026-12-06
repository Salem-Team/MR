<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_work_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->unique();

            $table->unsignedInteger('projects_total')->default(0);
            $table->unsignedInteger('projects_planning')->default(0);
            $table->unsignedInteger('projects_in_progress')->default(0);
            $table->unsignedInteger('projects_on_hold')->default(0);
            $table->unsignedInteger('projects_completed')->default(0);
            $table->unsignedInteger('projects_cancelled')->default(0);

            $table->unsignedInteger('tasks_total')->default(0);
            $table->unsignedInteger('tasks_todo')->default(0);
            $table->unsignedInteger('tasks_in_progress')->default(0);
            $table->unsignedInteger('tasks_review')->default(0);
            $table->unsignedInteger('tasks_completed')->default(0);
            $table->unsignedInteger('tasks_cancelled')->default(0);

            $table->unsignedInteger('contracts_total')->default(0);
            $table->unsignedInteger('contracts_draft')->default(0);
            $table->unsignedInteger('contracts_active')->default(0);
            $table->unsignedInteger('contracts_completed')->default(0);
            $table->unsignedInteger('contracts_cancelled')->default(0);
            $table->unsignedInteger('contracts_expired')->default(0);
            $table->decimal('contracts_active_value_sum', 14, 2)->default(0);

            $table->unsignedInteger('reconcile_version')->default(0);
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('tenant_role_work_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('role_key', 64);

            $table->unsignedInteger('projects_total')->default(0);
            $table->unsignedInteger('projects_planning')->default(0);
            $table->unsignedInteger('projects_in_progress')->default(0);
            $table->unsignedInteger('projects_on_hold')->default(0);
            $table->unsignedInteger('projects_completed')->default(0);
            $table->unsignedInteger('projects_cancelled')->default(0);

            $table->unsignedInteger('tasks_total')->default(0);
            $table->unsignedInteger('tasks_todo')->default(0);
            $table->unsignedInteger('tasks_in_progress')->default(0);
            $table->unsignedInteger('tasks_review')->default(0);
            $table->unsignedInteger('tasks_completed')->default(0);
            $table->unsignedInteger('tasks_cancelled')->default(0);

            $table->unsignedInteger('contracts_total')->default(0);
            $table->unsignedInteger('contracts_draft')->default(0);
            $table->unsignedInteger('contracts_active')->default(0);
            $table->unsignedInteger('contracts_completed')->default(0);
            $table->unsignedInteger('contracts_cancelled')->default(0);
            $table->unsignedInteger('contracts_expired')->default(0);
            $table->decimal('contracts_active_value_sum', 14, 2)->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'role_key']);
            $table->index('tenant_id');
            $table->index(['tenant_id', 'role_key']);
        });

        Schema::create('dashboard_user_work_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('tenant_id');

            $table->unsignedInteger('projects_total')->default(0);
            $table->unsignedInteger('projects_planning')->default(0);
            $table->unsignedInteger('projects_in_progress')->default(0);
            $table->unsignedInteger('projects_on_hold')->default(0);
            $table->unsignedInteger('projects_completed')->default(0);
            $table->unsignedInteger('projects_cancelled')->default(0);

            $table->unsignedInteger('tasks_total')->default(0);
            $table->unsignedInteger('tasks_todo')->default(0);
            $table->unsignedInteger('tasks_in_progress')->default(0);
            $table->unsignedInteger('tasks_review')->default(0);
            $table->unsignedInteger('tasks_completed')->default(0);
            $table->unsignedInteger('tasks_cancelled')->default(0);

            $table->unsignedInteger('contracts_total')->default(0);
            $table->unsignedInteger('contracts_draft')->default(0);
            $table->unsignedInteger('contracts_active')->default(0);
            $table->unsignedInteger('contracts_completed')->default(0);
            $table->unsignedInteger('contracts_cancelled')->default(0);
            $table->unsignedInteger('contracts_expired')->default(0);
            $table->decimal('contracts_active_value_sum', 14, 2)->default(0);

            $table->unsignedInteger('reconcile_version')->default(0);
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'tenant_id']);
            $table->index('tenant_id');
            $table->index('user_id');
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_user_work_counters');
        Schema::dropIfExists('tenant_role_work_counters');
        Schema::dropIfExists('tenant_work_counters');
    }
};
