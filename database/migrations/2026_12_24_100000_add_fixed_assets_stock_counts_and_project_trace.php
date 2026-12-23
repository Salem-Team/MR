<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $t) {
            $t->decimal('purchase_price', 15, 2)->nullable();
            $t->decimal('scrap_value', 15, 2)->default(0);
            $t->string('depreciation_method', 20)->nullable(); // straight_line | declining_balance
            $t->unsignedInteger('useful_life_months')->nullable();
            $t->date('depreciation_start_date')->nullable();
        });
        Schema::create('asset_additions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->date('added_on');
            $t->decimal('amount', 15, 2);
            $t->string('description');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('asset_depreciations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->string('period', 7); // Y-m
            $t->decimal('amount', 15, 2);
            $t->unsignedBigInteger('journal_entry_id')->nullable();
            $t->timestamps();
            $t->unique(['asset_id', 'period']); // لا إهلاك مرتين لنفس الشهر
        });
        Schema::create('stock_counts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->date('count_date');
            $t->string('status', 20)->default('draft'); // draft | approved
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_count_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->integer('system_qty');
            $t->integer('counted_qty')->nullable();
        });
        Schema::table('client_material_returns', fn (Blueprint $t) => $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('supply_orders', fn (Blueprint $t) => $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('supply_orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));
        Schema::table('client_material_returns', fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('asset_additions');
        Schema::table('assets', fn (Blueprint $t) => $t->dropColumn(['purchase_price', 'scrap_value', 'depreciation_method', 'useful_life_months', 'depreciation_start_date']));
    }
};
