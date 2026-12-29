<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ترتيب وأسماء مراحل الرحلة الخاصة بالعميل؛ null = يتبع الافتراضي
        Schema::table('clients', fn (Blueprint $t) => $t->json('stage_overrides')->nullable());
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn('stage_overrides'));
    }
};
