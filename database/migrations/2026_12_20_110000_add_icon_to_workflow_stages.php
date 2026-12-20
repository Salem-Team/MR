<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أيقونة يختارها المستخدم لكل مرحلة؛ الفارغ = الأيقونة الافتراضية. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $t) => $t->string('icon', 60)->nullable());
    }

    public function down(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $t) => $t->dropColumn('icon'));
    }
};
