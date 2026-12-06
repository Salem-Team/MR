<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // First, we need to handle any existing JSON data
        // Get all inventory items with images
        $items = DB::table('inventory_items')->whereNotNull('image')->get();

        foreach ($items as $item) {
            $image = $item->image;

            // If it's already a string path, keep it as is
            // If it's JSON, extract the first image path
            if ($image && str_starts_with($image, '[')) {
                $decoded = json_decode($image, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    $image = $decoded[0];
                } else {
                    $image = null;
                }

                DB::table('inventory_items')
                    ->where('id', $item->id)
                    ->update(['image' => $image]);
            }
        }

        // Now change the column type to string
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('inventory_items', function (Blueprint $table) {
                $table->string('image', 500)->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->json('image')->nullable()->change();
        });
    }
};
