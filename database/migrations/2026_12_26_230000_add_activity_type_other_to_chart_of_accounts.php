<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** اسم النشاط عند اختيار «أخرى». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', fn (Blueprint $table) => $table->string('activity_type_other', 100)->nullable());
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', fn (Blueprint $table) => $table->dropColumn('activity_type_other'));
    }
};
