<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سجلات قديمة بدون branch_id تجعل ترقيم «لكل فرع» يبدو وكأنه لا يعمل.
 * نعبّي الفرع من العميل المرتبط حيثما أمكن.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('client_files') && Schema::hasColumn('client_files', 'branch_id')) {
            DB::table('client_files')
                ->whereNull('branch_id')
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
        }

        if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'branch_id')) {
            DB::table('projects')
                ->whereNull('branch_id')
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
        }
    }

    public function down(): void
    {
        // لا نعكس التعبئة — البيانات كانت ناقصة أصلاً.
    }
};
