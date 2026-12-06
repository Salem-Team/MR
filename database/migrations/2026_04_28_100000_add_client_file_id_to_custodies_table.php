<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->foreignId('client_file_id')
                ->nullable()
                ->after('branch_id')
                ->constrained('client_files')
                ->onDelete('set null')
                ->comment('الملف الذي تخدمه هذه العهدة');
        });
    }

    public function down(): void
    {
        Schema::table('custodies', function (Blueprint $table) {
            $table->dropForeign(['client_file_id']);
            $table->dropColumn('client_file_id');
        });
    }
};
