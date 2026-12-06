<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_schema', function (Blueprint $table) {
            if (! Schema::hasColumn('payroll_schema', 'name')) {
                $table->string('name')->default('Default')->after('id');
            }
            if (! Schema::hasColumn('payroll_schema', 'name_ar')) {
                $table->string('name_ar')->nullable()->after('name');
            }
            if (! Schema::hasColumn('payroll_schema', 'is_default')) {
                $table->boolean('is_default')->default(false)->after('leave_deduction_daily_ratio');
            }
            if (! Schema::hasColumn('payroll_schema', 'bonus_default')) {
                $table->decimal('bonus_default', 10, 2)->default(0)->after('is_default');
            }
            if (! Schema::hasColumn('payroll_schema', 'incentive_items')) {
                $table->json('incentive_items')->nullable()->after('bonus_default');
            }
        });

        if (Schema::hasTable('payroll_schema')) {
            $firstId = DB::table('payroll_schema')->orderBy('id')->value('id');
            if ($firstId) {
                DB::table('payroll_schema')->where('id', $firstId)->update([
                    'name' => 'Default',
                    'name_ar' => 'قالب افتراضي',
                    'is_default' => true,
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'payroll_mode')) {
                $table->string('payroll_mode', 20)->default('schema')->after('salary');
            }
            if (! Schema::hasColumn('users', 'payroll_schema_id')) {
                $table->foreignId('payroll_schema_id')->nullable()->after('payroll_mode')->constrained('payroll_schema')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'payroll_custom_json')) {
                $table->json('payroll_custom_json')->nullable()->after('payroll_schema_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'payroll_custom_json')) {
                $table->dropColumn('payroll_custom_json');
            }
            if (Schema::hasColumn('users', 'payroll_schema_id')) {
                $table->dropForeign(['payroll_schema_id']);
                $table->dropColumn('payroll_schema_id');
            }
            if (Schema::hasColumn('users', 'payroll_mode')) {
                $table->dropColumn('payroll_mode');
            }
        });

        Schema::table('payroll_schema', function (Blueprint $table) {
            foreach (['incentive_items', 'bonus_default', 'is_default', 'name_ar', 'name'] as $col) {
                if (Schema::hasColumn('payroll_schema', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
