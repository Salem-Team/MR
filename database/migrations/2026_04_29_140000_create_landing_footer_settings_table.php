<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('landing_footer_settings')) {
            return;
        }

        Schema::create('landing_footer_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('map_enabled')->default(true);
            $table->unsignedSmallInteger('map_height_px')->default(360);
            $table->text('map_embed_url')->nullable();
            $table->string('map_external_url', 2048)->nullable();
            $table->string('footer_tagline', 500)->nullable();
            $table->text('footer_intro')->nullable();
            $table->string('heading_about', 120)->nullable();
            $table->string('heading_services', 120)->nullable();
            $table->string('heading_quick_links', 120)->nullable();
            $table->string('heading_contact', 120)->nullable();
            $table->boolean('show_vendor_credit')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_footer_settings');
    }
};
