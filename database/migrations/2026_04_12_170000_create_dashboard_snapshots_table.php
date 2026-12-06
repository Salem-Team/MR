<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dashboard_snapshots')) {
            Schema::create('dashboard_snapshots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                /** sha256 hex of dashboard cache key (user + range + permission bits) */
                $table->char('snapshot_hash', 64)->unique();
                $table->json('payload');
                $table->timestamp('computed_at')->index();
                /** Global {@see CacheKeyRegistry::dashboardVersion()} when row was written */
                $table->unsignedInteger('dashboard_cache_version')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_snapshots');
    }
};
