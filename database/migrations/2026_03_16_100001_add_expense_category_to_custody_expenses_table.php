<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * نوع المصروف بالتفصيل: رسوم، مواصلات، أخرى (مع وصف)
     */
    public function up(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->string('expense_category', 30)->default('other')->after('type')
                ->comment('fees=رسوم, transportation=مواصلات, other=أخرى');
        });
    }

    public function down(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropColumn('expense_category');
        });
    }
};
