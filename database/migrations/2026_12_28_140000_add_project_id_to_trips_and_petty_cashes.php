<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['trips', 'petty_cashes'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['trips', 'petty_cashes'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('project_id'));
        }
    }
};
