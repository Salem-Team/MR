<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ربط النواقص بمشروع: لمعرفة ما ينقص كل مشروع وما يُطلب له. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_materials', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('client_id')->index()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('client_materials', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropIndex(['project_id']);
            $table->dropColumn('project_id');
        });
    }
};
