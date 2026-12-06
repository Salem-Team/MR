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
        Schema::table('inventory_items', function (Blueprint $table) {
            // Rename 'images' to 'image' if 'images' exists
            if (Schema::hasColumn('inventory_items', 'images')) {
                $table->renameColumn('images', 'image');
            }
            // If 'image' doesn't exist (and 'images' didn't exist), create it
            elseif (! Schema::hasColumn('inventory_items', 'image')) {
                $table->json('image')->nullable()->after('notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_items', 'image')) {
                $table->renameColumn('image', 'images');
            }
        });
    }
};
