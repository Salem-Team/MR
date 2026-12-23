<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contracts') && ! Schema::hasColumn('contracts', 'project_id')) {
            Schema::table('contracts', function (Blueprint $table) {
                $table->string('execution_type')->nullable();
                $table->decimal('fee_percent', 5, 2)->nullable();
                $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            });
        }

        if (Schema::hasTable('system_settings') && ! Schema::hasColumn('system_settings', 'auto_create_project_from_contract')) {
            Schema::table('system_settings', function (Blueprint $table) {
                $table->boolean('auto_create_project_from_contract')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn(['execution_type', 'fee_percent']);
        });
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('auto_create_project_from_contract');
        });
    }
};
