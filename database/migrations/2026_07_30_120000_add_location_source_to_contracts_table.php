<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            if (! Schema::hasColumn('contracts', 'location_type')) {
                $table->string('location_type', 20)->nullable()->after('location_link');
            }
            if (! Schema::hasColumn('contracts', 'location_id')) {
                $table->unsignedBigInteger('location_id')->nullable()->after('location_type');
            }
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->index(['location_type', 'location_id'], 'contracts_location_type_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex('contracts_location_type_id_index');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['location_type', 'location_id']);
        });
    }
};
