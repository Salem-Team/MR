<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** delivered_qty: ما صُرف للعميل من حجزه؛ reserved_consumed: ما استهلكته حركة الصرف من الحجز (ليعيده العكس). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_materials', fn (Blueprint $t) => $t->unsignedInteger('delivered_qty')->default(0));
        Schema::table('stock_movements', fn (Blueprint $t) => $t->unsignedInteger('reserved_consumed')->default(0));
    }

    public function down(): void
    {
        Schema::table('client_materials', fn (Blueprint $t) => $t->dropColumn('delivered_qty'));
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropColumn('reserved_consumed'));
    }
};
