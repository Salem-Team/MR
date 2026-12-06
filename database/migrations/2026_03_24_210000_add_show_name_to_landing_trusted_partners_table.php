<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_trusted_partners', function (Blueprint $table) {
            if (! Schema::hasColumn('landing_trusted_partners', 'show_name')) {
                $table->boolean('show_name')->default(true)->after('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('landing_trusted_partners', function (Blueprint $table) {
            if (Schema::hasColumn('landing_trusted_partners', 'show_name')) {
                $table->dropColumn('show_name');
            }
        });
    }
};
