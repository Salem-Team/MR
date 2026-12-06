<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('custody_project');

        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('custodies', function (Blueprint $table) use ($sqlite) {
            if (Schema::hasColumn('custodies', 'client_id')) {
                if ($sqlite) {
                    $this->dropSqliteColumnIndexes('custodies', 'client_id');
                }
                $table->dropForeign(['client_id']);
                $table->dropColumn('client_id');
            }
            if (Schema::hasColumn('custodies', 'project_id')) {
                if ($sqlite) {
                    $this->dropSqliteColumnIndexes('custodies', 'project_id');
                }
                $table->dropForeign(['project_id']);
                $table->dropColumn('project_id');
            }
        });

        Schema::table('custody_expenses', function (Blueprint $table) use ($sqlite) {
            if (Schema::hasColumn('custody_expenses', 'client_id')) {
                if ($sqlite) {
                    $this->dropSqliteColumnIndexes('custody_expenses', 'client_id');
                }
                $table->dropForeign(['client_id']);
                $table->dropColumn('client_id');
            }
            if (Schema::hasColumn('custody_expenses', 'task_id')) {
                if ($sqlite) {
                    $this->dropSqliteColumnIndexes('custody_expenses', 'task_id');
                }
                $table->dropForeign(['task_id']);
                $table->dropColumn('task_id');
            }
            if (Schema::hasColumn('custody_expenses', 'project_id')) {
                if ($sqlite) {
                    $this->dropSqliteColumnIndexes('custody_expenses', 'project_id');
                }
                $table->dropForeign(['project_id']);
                $table->dropColumn('project_id');
            }
        });
    }

    /**
     * SQLite: فهارس الأعمدة تمنع DROP COLUMN حتى بعد إزالة الـ FK — نحذفها صراحةً.
     */
    private function dropSqliteColumnIndexes(string $table, string $column): void
    {
        $candidates = [
            "{$table}_{$column}_index",
            "{$table}_{$column}_foreign",
        ];
        foreach ($candidates as $name) {
            try {
                DB::statement('DROP INDEX IF EXISTS "'.$name.'"');
            } catch (\Throwable) {
                // تجاهل — قد يختلف الاسم أو يكون محذوفاً
            }
        }
    }

    public function down(): void
    {
        // عمداً غير قابل للعكس تلقائياً — استعد من نسخة احتياطية عند الحاجة.
    }
};
