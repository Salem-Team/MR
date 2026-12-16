<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_material_returns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->index();
            $t->unsignedBigInteger('client_id')->index();
            $t->foreignId('client_material_id')->nullable()->constrained('client_materials')->nullOnDelete();
            $t->string('name');
            $t->string('unit', 50);
            $t->string('type', 20);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('note', 1000)->nullable();
            // لعكس العملية عند التعديل (request_qty = الجزء اللي قلّل طلب العميل)
            $t->unsignedInteger('request_qty')->default(0);
            $t->decimal('available_cut', 12, 2)->default(0);
            $t->unsignedBigInteger('unlinked_supply_order_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_material_returns');
    }
};
