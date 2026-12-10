<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->integer('reserved_quantity')->default(0)->after('quantity');
            $table->string('unit', 50)->nullable()->after('category'); // يطابق وحدة الخامة عند الاستلام
        });
        Schema::table('client_materials', function (Blueprint $table) {
            $table->integer('reserved_qty')->default(0)->after('available_qty');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', fn (Blueprint $t) => $t->dropColumn(['reserved_quantity', 'unit']));
        Schema::table('client_materials', fn (Blueprint $t) => $t->dropColumn('reserved_qty'));
    }
};
