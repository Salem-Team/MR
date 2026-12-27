<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مسؤولية التلف: مشروع محدد = العميل مسؤول وتدخل تكلفته؛ فارغ = على المخزن. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damage_records', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('warehouse_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('damage_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
