<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_brands')) {
            return;
        }

        Schema::create('platform_brands', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_default')->default(false)->index();
            $table->string('display_name')->nullable();
            $table->string('display_name_ar')->nullable();
            $table->string('short_name')->nullable();
            $table->string('logo_light')->nullable();
            $table->string('logo_dark')->nullable();
            $table->string('favicon')->nullable();
            $table->json('colors')->nullable();
            $table->string('website_title')->nullable();
            $table->text('website_description')->nullable();
            $table->string('export_prefix')->nullable();
            $table->string('mobile_app_name')->nullable();
            $table->string('domain')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_brands');
    }
};
