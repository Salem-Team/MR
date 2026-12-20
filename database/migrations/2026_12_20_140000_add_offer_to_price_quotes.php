<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** بيانات العرض الفني (عنوان فرعي، مدينة، مشروع، قوائم الأعمال...) كـ JSON. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_quotes', fn (Blueprint $t) => $t->json('offer')->nullable());
    }

    public function down(): void
    {
        Schema::table('price_quotes', fn (Blueprint $t) => $t->dropColumn('offer'));
    }
};
