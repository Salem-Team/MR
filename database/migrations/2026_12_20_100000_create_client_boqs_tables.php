<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_boqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('client_id')->unique()->constrained('clients')->cascadeOnDelete();
            $table->string('number')->nullable();
            $table->date('issued_at')->nullable();
            $table->string('status')->default('draft');
            $table->decimal('admin_pct', 5, 2)->default(10);
            $table->decimal('vat_pct', 5, 2)->default(14);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('supervision_pct', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('client_boq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_boq_id')->constrained('client_boqs')->cascadeOnDelete();
            $table->unsignedInteger('group_no');
            $table->string('group_name');
            $table->string('code')->nullable();
            $table->text('description');
            $table->string('unit', 30);
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_boq_items');
        Schema::dropIfExists('client_boqs');
    }
};
