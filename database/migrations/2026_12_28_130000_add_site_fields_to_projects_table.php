<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** بيانات الموقع والوحدة لمشاريع المقاولات والتشطيبات. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('work_type')->nullable();
            $table->string('unit_type')->nullable();
            // نص كما في العميل: قيم مثل «173+100»
            $table->text('unit_area')->nullable();
            // عنوان أو رابط الخريطة
            $table->text('site_address')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['work_type', 'unit_type', 'unit_area', 'site_address']));
    }
};
