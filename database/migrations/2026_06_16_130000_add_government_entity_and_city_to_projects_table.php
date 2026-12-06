<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('government_entity')->nullable()->after('description')->comment('الجهة / الجهة الحكومية');
            $table->string('city', 255)->nullable()->after('government_entity')->comment('المدينة');
            $table->index('government_entity');
            $table->index('city');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['government_entity']);
            $table->dropIndex(['city']);
            $table->dropColumn(['government_entity', 'city']);
        });
    }
};
