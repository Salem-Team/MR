<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('roadmaps', function (Blueprint $table) {
            $table->enum('type', ['company', 'project'])->default('project')->after('description');
        });

        if (DB::getDriverName() !== 'sqlite') {
            // إزالة foreign key constraint أولاً ثم إضافة nullable
            Schema::table('roadmaps', function (Blueprint $table) {
                $table->dropForeign(['project_id']);
            });

            Schema::table('roadmaps', function (Blueprint $table) {
                $table->foreignId('project_id')->nullable()->change();
                $table->foreign('project_id')->references('id')->on('projects')->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roadmaps', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
        });

        Schema::table('roadmaps', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable(false)->change();
            $table->foreign('project_id')->references('id')->on('projects')->onDelete('cascade');
            $table->dropColumn('type');
        });
    }
};
