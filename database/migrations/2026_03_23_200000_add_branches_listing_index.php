<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Speeds up API/index filters on is_active with latest() ordering.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->index(['is_active', 'created_at'], 'branches_is_active_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropIndex('branches_is_active_created_at_index');
        });
    }
};
