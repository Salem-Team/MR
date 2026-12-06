<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('asset_tag')->unique()->nullable(); // Unique asset identifier
            $table->string('serial_number')->nullable();
            $table->text('description')->nullable();
            $table->string('category')->nullable(); // Laptop, Monitor, Phone, etc.
            $table->string('brand')->nullable(); // Dell, HP, Apple, etc.
            $table->string('model')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_price', 10, 2)->nullable();
            $table->string('warranty_until')->nullable();
            $table->enum('condition', ['new', 'good', 'fair', 'damaged', 'retired'])->default('new');
            $table->enum('status', ['available', 'assigned', 'maintenance', 'retired'])->default('available');
            $table->unsignedBigInteger('assigned_to')->nullable(); // User ID
            $table->timestamp('assigned_at')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->string('images', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('assigned_to')->references('id')->on('users')->onDelete('set null');
            $table->index(['category', 'status']);
            $table->index(['assigned_to']);
            $table->index(['status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
