<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** حقول المرحلة وشروطها الأساسية؛ فارغ = السلوك الافتراضي. */
    public function up(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $table) => $table->json('config')->nullable());
    }

    public function down(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $table) => $table->dropColumn('config'));
    }
};
