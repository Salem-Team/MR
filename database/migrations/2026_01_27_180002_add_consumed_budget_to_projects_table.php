<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * المبلغ المستهلك من ميزانية المشروع (من عهد رسوم وأتعاب)
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('consumed_budget_amount', 15, 2)->default(0)->after('budget')
                ->comment('المبلغ المستهلك من الميزانية (عهد مالية)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('consumed_budget_amount');
        });
    }
};
