<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * ربط المصروف بمشروع (اختياري) — صرف على أي مشروع
     */
    public function up(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('task_id')->constrained('projects')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
        });
    }
};
