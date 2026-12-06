<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            if (! Schema::hasColumn('custodies', 'client_id')) {
                $table->foreignId('client_id')
                    ->nullable()
                    ->after('employee_id')
                    ->constrained('clients')
                    ->onDelete('set null');
                $table->index('client_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            if (Schema::hasColumn('custodies', 'client_id')) {
                $table->dropForeign(['client_id']);
                $table->dropColumn('client_id');
            }
        });
    }
};
