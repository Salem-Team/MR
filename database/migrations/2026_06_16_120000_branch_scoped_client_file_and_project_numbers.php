<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('client_files') && ! Schema::hasColumn('client_files', 'branch_id')) {
            Schema::table('client_files', function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('client_id')->constrained('branches')->nullOnDelete();
            });

            DB::table('client_files')
                ->whereNotNull('client_id')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $branchId = DB::table('clients')->where('id', $row->client_id)->value('branch_id');
                        if ($branchId !== null) {
                            DB::table('client_files')->where('id', $row->id)->update(['branch_id' => $branchId]);
                        }
                    }
                });

            Schema::table('client_files', function (Blueprint $table) {
                $table->dropUnique(['file_number']);
                $table->unique(['branch_id', 'file_number']);
                $table->index(['branch_id', 'file_number']);
            });
        }

        if (Schema::hasTable('projects') && ! Schema::hasColumn('projects', 'branch_id')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('client_id')->constrained('branches')->nullOnDelete();
            });

            DB::table('projects')
                ->whereNotNull('client_id')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $branchId = DB::table('clients')->where('id', $row->client_id)->value('branch_id');
                        if ($branchId !== null) {
                            DB::table('projects')->where('id', $row->id)->update(['branch_id' => $branchId]);
                        }
                    }
                });

            Schema::table('projects', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->unique(['branch_id', 'code']);
                $table->index(['branch_id', 'code']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'branch_id')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropUnique(['branch_id', 'code']);
                $table->dropIndex(['branch_id', 'code']);
                $table->unique(['code']);
                $table->dropConstrainedForeignId('branch_id');
            });
        }

        if (Schema::hasTable('client_files') && Schema::hasColumn('client_files', 'branch_id')) {
            Schema::table('client_files', function (Blueprint $table) {
                $table->dropUnique(['branch_id', 'file_number']);
                $table->dropIndex(['branch_id', 'file_number']);
                $table->unique(['file_number']);
                $table->dropConstrainedForeignId('branch_id');
            });
        }
    }
};
