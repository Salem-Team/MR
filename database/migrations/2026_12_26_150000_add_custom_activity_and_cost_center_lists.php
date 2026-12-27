<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_centers', function (Blueprint $table) {
            $table->json('sub_statements')->nullable();
            $table->json('expense_types')->nullable();
            $table->json('spend_parties')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cost_centers', fn (Blueprint $table) => $table->dropColumn(['sub_statements', 'expense_types', 'spend_parties']));
    }
};
