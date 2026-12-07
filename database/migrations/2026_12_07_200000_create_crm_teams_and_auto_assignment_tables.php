<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('name', 100);
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('crm_team_user', function (Blueprint $table) {
            $table->foreignId('crm_team_id')->constrained('crm_teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['crm_team_id', 'user_id']);
        });

        Schema::create('crm_auto_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->unique()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->json('team_ids')->nullable();
            $table->json('user_ids')->nullable();
            $table->unsignedBigInteger('turn')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_auto_assignments');
        Schema::dropIfExists('crm_team_user');
        Schema::dropIfExists('crm_teams');
    }
};
