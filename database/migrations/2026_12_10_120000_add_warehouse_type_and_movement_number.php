<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('type', 20)->default('main')->after('code'); // main | site | sub
            $table->unsignedBigInteger('client_id')->nullable()->after('type');
            $table->unsignedInteger('capacity')->nullable()->after('location');
            $table->index('client_id');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('number', 30)->nullable()->after('id');
            $table->unsignedBigInteger('client_id')->nullable()->after('warehouse_id');
            $table->index('client_id');
        });

        // رقم لكل حركة قديمة: MV-<سنة>-<تسلسل 4 أرقام> لكل مستأجر ولكل سنة بترتيب المعرّف
        $seq = [];
        DB::table('stock_movements')->orderBy('id')->select('id', 'tenant_id', 'created_at')->chunkById(500, function ($rows) use (&$seq) {
            foreach ($rows as $r) {
                $year = $r->created_at ? date('Y', strtotime($r->created_at)) : date('Y');
                $key = ($r->tenant_id ?? 0).'-'.$year;
                $seq[$key] = ($seq[$key] ?? 0) + 1;
                DB::table('stock_movements')->where('id', $r->id)
                    ->update(['number' => sprintf('MV-%s-%04d', $year, $seq[$key])]);
            }
        });

        Schema::table('stock_movements', fn (Blueprint $t) => $t->unique(['tenant_id', 'number']));
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->dropUnique(['tenant_id', 'number']);
            $t->dropIndex(['client_id']);
            $t->dropColumn(['number', 'client_id']);
        });
        Schema::table('warehouses', function (Blueprint $t) {
            $t->dropIndex(['client_id']);
            $t->dropColumn(['type', 'client_id', 'capacity']);
        });
    }
};
