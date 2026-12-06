<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_trusted_partners', function (Blueprint $table) {
            if (! Schema::hasColumn('landing_trusted_partners', 'logo_path')) {
                $table->string('logo_path')->nullable()->after('icon');
            }
        });
    }

    public function down(): void
    {
        Schema::table('landing_trusted_partners', function (Blueprint $table) {
            if (Schema::hasColumn('landing_trusted_partners', 'logo_path')) {
                $table->dropColumn('logo_path');
            }
        });
    }
};
