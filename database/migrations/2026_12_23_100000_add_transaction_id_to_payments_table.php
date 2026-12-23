<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'transaction_id')) {
            Schema::table('payments', fn (Blueprint $table) => $table->string('transaction_id')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'transaction_id')) {
            Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('transaction_id'));
        }
    }
};
