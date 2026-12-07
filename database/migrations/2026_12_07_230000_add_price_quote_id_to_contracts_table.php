<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contracts') || Schema::hasColumn('contracts', 'price_quote_id')) {
            return;
        }

        Schema::table('contracts', function (Blueprint $table) {
            $table->foreignId('price_quote_id')
                ->nullable()
                ->unique()
                ->after('client_id')
                ->constrained('price_quotes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('contracts') || ! Schema::hasColumn('contracts', 'price_quote_id')) {
            return;
        }

        Schema::table('contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_quote_id');
        });
    }
};
