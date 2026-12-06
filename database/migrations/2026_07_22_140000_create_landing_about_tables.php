<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_about_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_visible')->default(true);
            $table->string('eyebrow', 120)->default('عن المكتب');
            $table->string('title', 200)->default('من نحن');
            $table->string('subtitle', 300)->nullable();
            $table->text('body')->nullable();
            $table->string('cta_label', 120)->nullable();
            $table->string('cta_href', 255)->nullable();
            $table->string('visual_brand_label', 120)->nullable();
            $table->json('highlights')->nullable();
            $table->string('why_eyebrow', 120)->default('لماذا نحن');
            $table->string('why_title', 200)->default('لماذا تختارنا');
            $table->string('why_subtitle', 400)->nullable();
            $table->timestamps();
        });

        Schema::create('landing_feature_items', function (Blueprint $table) {
            $table->id();
            $table->string('icon', 80)->default('tabler-award');
            $table->string('title', 200);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_feature_items');
        Schema::dropIfExists('landing_about_settings');
    }
};
