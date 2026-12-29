<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** users.salary هو السعر: للشهر أو لليوم أو للساعة حسب هذا النوع. */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('pay_type', 10)->default('monthly'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('pay_type'));
    }
};
