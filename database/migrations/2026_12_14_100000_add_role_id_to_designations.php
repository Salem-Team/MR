<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designations', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->unique()->constrained('roles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('designations', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropUnique(['role_id']);
            $table->dropColumn('role_id');
        });
    }
};
