<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** حساب البوابة قد يكون برقم الهاتف بلا بريد، فلا يكفي البريد لربطه بالعميل. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'portal_client_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('portal_client_id')->nullable()->constrained('clients')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('portal_client_id');
        });
    }
};
