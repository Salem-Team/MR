<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_about_settings', function (Blueprint $table) {
            $table->boolean('why_is_visible')->default(true)->after('is_visible');
            $table->string('visual_tagline', 160)->nullable()->after('visual_brand_label');

            $table->string('hero_title', 200)->nullable()->after('why_subtitle');
            $table->string('hero_subtitle', 500)->nullable();
            $table->string('hero_cta_primary_label', 120)->nullable();
            $table->string('hero_cta_primary_href', 255)->nullable();
            $table->string('hero_cta_secondary_label', 120)->nullable();
            $table->string('hero_cta_secondary_href', 255)->nullable();

            $table->string('services_eyebrow', 120)->nullable();
            $table->string('services_title', 200)->nullable();
            $table->string('services_subtitle', 400)->nullable();
            $table->string('services_cta_label', 120)->nullable();

            $table->string('process_eyebrow', 120)->nullable();
            $table->string('process_title', 200)->nullable();
            $table->string('process_subtitle', 400)->nullable();

            $table->string('cta_title', 200)->nullable();
            $table->string('cta_subtitle', 400)->nullable();
            $table->string('cta_button_label', 120)->nullable();
            $table->string('cta_button_href', 255)->nullable();

            $table->string('contact_eyebrow', 120)->nullable();
            $table->string('contact_title', 200)->nullable();
            $table->string('contact_subtitle', 400)->nullable();
            $table->string('contact_form_intro', 300)->nullable();

            $table->string('sticky_cta_text', 200)->nullable();
            $table->string('articles_eyebrow', 120)->nullable();
        });

        Schema::create('landing_process_steps', function (Blueprint $table) {
            $table->id();
            $table->string('icon', 80)->default('tabler-circle-check');
            $table->string('title', 200);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_process_steps');

        Schema::table('landing_about_settings', function (Blueprint $table) {
            $table->dropColumn([
                'why_is_visible',
                'visual_tagline',
                'hero_title',
                'hero_subtitle',
                'hero_cta_primary_label',
                'hero_cta_primary_href',
                'hero_cta_secondary_label',
                'hero_cta_secondary_href',
                'services_eyebrow',
                'services_title',
                'services_subtitle',
                'services_cta_label',
                'process_eyebrow',
                'process_title',
                'process_subtitle',
                'cta_title',
                'cta_subtitle',
                'cta_button_label',
                'cta_button_href',
                'contact_eyebrow',
                'contact_title',
                'contact_subtitle',
                'contact_form_intro',
                'sticky_cta_text',
                'articles_eyebrow',
            ]);
        });
    }
};
