<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('contract_number')->nullable()->change();
            $table->foreignId('client_id')->nullable()->change();
            $table->decimal('value', 12, 2)->nullable()->change();
            $table->date('start_date')->nullable()->change();
            $table->string('party_type', 20)->nullable()->after('client_id'); // client, employee, other
            $table->unsignedBigInteger('party_id')->nullable()->after('party_type'); // client_id or user_id
            $table->string('party_name', 500)->nullable()->after('party_id'); // للطرف الآخر (نص حر)
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('contract_number')->nullable(false)->change();
            $table->foreignId('client_id')->nullable(false)->change();
            $table->decimal('value', 12, 2)->nullable(false)->change();
            $table->date('start_date')->nullable(false)->change();
            $table->dropColumn(['party_type', 'party_id', 'party_name']);
        });
    }
};
