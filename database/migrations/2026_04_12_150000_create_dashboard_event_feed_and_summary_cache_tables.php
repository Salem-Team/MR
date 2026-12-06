<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dashboard_event_feed')) {
            Schema::create('dashboard_event_feed', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                /** task|invoice|payment|contract|project — display routing only */
                $table->string('type', 32)->index();
                $table->unsignedBigInteger('entity_id');
                /** For RBAC: portal users only see rows matching their linked client. */
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->json('payload');
                $table->timestamp('created_at')->useCurrent();

                $table->index(['tenant_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('dashboard_summary_cache')) {
            Schema::create('dashboard_summary_cache', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('cache_key', 191)->unique();
                $table->json('payload');
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();

                $table->index(['tenant_id', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_summary_cache');
        Schema::dropIfExists('dashboard_event_feed');
    }
};
