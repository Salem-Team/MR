<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['payments', 'invoices', 'client_file_invoice_payments'];

    public function up(): void
    {
        // إنستاباي: عمود المصروفات enum فنحوّله لنص (كما حدث في المدفوعات)
        Schema::table('expenses', fn (Blueprint $t) => $t->string('payment_method', 30)->default('cash')->change());

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->unsignedBigInteger('cost_center_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $t) {
                $t->dropIndex(['cost_center_id']);
                $t->dropColumn('cost_center_id');
            });
        }
    }
};
