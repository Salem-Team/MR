<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // null = خامة قديمة أو مستوردة: تُحسب من إجمالي المخازن كما كانت.
    public function up(): void
    {
        if (! Schema::hasColumn('client_materials', 'warehouse_id')) {
            Schema::table('client_materials', fn (Blueprint $t) => $t->unsignedBigInteger('warehouse_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('client_materials', 'warehouse_id')) {
            Schema::table('client_materials', function (Blueprint $t) {
                $t->dropIndex(['warehouse_id']);
                $t->dropColumn('warehouse_id');
            });
        }
    }
};
