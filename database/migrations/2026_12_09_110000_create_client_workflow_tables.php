<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'areas')) {
            Schema::table('users', fn (Blueprint $t) => $t->json('areas')->nullable());
        }

        if (! Schema::hasTable('client_assignments')) {
            Schema::create('client_assignments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $t->foreignId('client_id')->constrained()->cascadeOnDelete();
                $t->string('stage', 20);
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->timestamp('assigned_at');
                $t->timestamp('completed_at')->nullable();
                $t->json('meta')->nullable();
                $t->timestamps();
                $t->index(['client_id', 'completed_at']);
                $t->index(['user_id', 'completed_at']);
            });
        }

        if (! Schema::hasTable('supply_orders')) {
            Schema::create('supply_orders', function (Blueprint $t) {
                $t->id();
                $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $t->foreignId('client_id')->constrained()->cascadeOnDelete();
                $t->string('number', 40);
                $t->enum('status', ['requested', 'ordered', 'received', 'cancelled'])->default('requested');
                $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('requested_at');
                $t->timestamp('received_at')->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'number']);
            });
        }

        if (! Schema::hasTable('client_materials')) {
            Schema::create('client_materials', function (Blueprint $t) {
                $t->id();
                $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $t->foreignId('client_id')->constrained()->cascadeOnDelete();
                $t->string('name');
                $t->string('spec')->nullable();
                $t->decimal('quantity', 12, 2);
                $t->string('unit', 30);
                $t->enum('availability', ['available', 'partial', 'unavailable'])->default('available');
                $t->decimal('available_qty', 12, 2)->default(0);
                $t->foreignId('supply_order_id')->nullable()->constrained('supply_orders')->nullOnDelete();
                $t->text('note')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_materials');
        Schema::dropIfExists('supply_orders');
        Schema::dropIfExists('client_assignments');
        if (Schema::hasColumn('users', 'areas')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('areas'));
        }
    }
};
