<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مركز التكلفة المختار في الصرف يصل لقيده؛ العمود النصي القديم يبقى للعرض والتصدير. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', fn (Blueprint $t) => $t->foreignId('cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('cost_center_id'));
    }
};
