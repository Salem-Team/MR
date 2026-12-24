<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value');
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('platform_settings');
    }
};
