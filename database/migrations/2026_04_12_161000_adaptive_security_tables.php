<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_security_profiles')) {
            Schema::create('user_security_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('last_login_country', 8)->nullable()->index();
            $table->string('last_user_agent_hash', 64)->nullable();
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->timestamp('last_login_at')->nullable()->index();
            $table->timestamps();
            });
        }

        if (Schema::hasTable('auth_audit_logs') && ! Schema::hasColumn('auth_audit_logs', 'risk_level')) {
            Schema::table('auth_audit_logs', function (Blueprint $table) {
                $table->string('risk_level', 16)->nullable()->index()->after('metadata');
                $table->unsignedTinyInteger('risk_score')->nullable()->index();
                $table->json('risk_signals')->nullable()->after('risk_score');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('auth_audit_logs')) {
            Schema::table('auth_audit_logs', function (Blueprint $table) {
                $table->dropColumn(['risk_level', 'risk_score', 'risk_signals']);
            });
        }

        Schema::dropIfExists('user_security_profiles');
    }
};
