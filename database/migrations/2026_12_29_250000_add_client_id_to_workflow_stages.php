<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** مرحلة تخص عميلاً واحداً؛ الفارغ = مرحلة مشتركة لكل العملاء. */
    public function up(): void
    {
        Schema::table('workflow_stages', fn (Blueprint $table) => $table->unsignedBigInteger('client_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('workflow_stages', function (Blueprint $table) {
            $table->dropIndex(['client_id']);
            $table->dropColumn('client_id');
        });
    }
};
