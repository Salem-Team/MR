<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', fn (Blueprint $t) => $t->boolean('is_asset')->default(false));
        Schema::table('stock_movements', fn (Blueprint $t) => $t->string('cost_center', 150)->nullable());
        Schema::create('asset_custody_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // الموظف صاحب العهدة
            $t->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 20); // assigned | returned | transferred
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_custody_logs');
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropColumn('cost_center'));
        Schema::table('inventory_items', fn (Blueprint $t) => $t->dropColumn('is_asset'));
    }
};
