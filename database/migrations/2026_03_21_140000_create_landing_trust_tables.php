<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_trust_settings', function (Blueprint $table) {
            $table->id();
            $table->string('heading', 500);
            $table->timestamps();
        });

        Schema::create('landing_trusted_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('icon', 80)->default('tabler-building');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_trusted_partners');
        Schema::dropIfExists('landing_trust_settings');
    }
};
