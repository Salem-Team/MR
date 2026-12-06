<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * العهدة المالية: تقسيم الصرف إلى رسوم (fees) وأتعاب/مصروفات (expenses)
     */
    public function up(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->string('type', 20)->default('expenses')->after('custody_id')
                ->comment('fees=رسوم, expenses=أتعاب/مصروفات');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('custody_expenses', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
