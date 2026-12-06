<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('resource_articles')) {
            return;
        }

        Schema::table('resource_articles', function (Blueprint $table) {
            if (! Schema::hasColumn('resource_articles', 'cover_image')) {
                $table->string('cover_image')->nullable()->after('slug');
            }
            if (! Schema::hasColumn('resource_articles', 'show_cta_button')) {
                $table->boolean('show_cta_button')->default(false)->after('faq_json');
            }
            if (! Schema::hasColumn('resource_articles', 'cta_button_text')) {
                $table->string('cta_button_text', 120)->default('سجل معانا')->after('show_cta_button');
            }
            if (! Schema::hasColumn('resource_articles', 'views_count')) {
                $table->unsignedBigInteger('views_count')->default(0)->after('cta_button_text');
            }
        });

        Schema::table('resource_articles', function (Blueprint $table) {
            if (! Schema::hasIndex('resource_articles', 'idx_resource_articles_status')) {
                $table->index('status', 'idx_resource_articles_status');
            }
            if (! Schema::hasIndex('resource_articles', 'idx_resource_articles_published')) {
                $table->index(['status', 'published_at'], 'idx_resource_articles_published');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('resource_articles')) {
            return;
        }

        Schema::table('resource_articles', function (Blueprint $table) {
            if (Schema::hasIndex('resource_articles', 'idx_resource_articles_status')) {
                $table->dropIndex('idx_resource_articles_status');
            }
            if (Schema::hasIndex('resource_articles', 'idx_resource_articles_published')) {
                $table->dropIndex('idx_resource_articles_published');
            }
        });

        $drops = array_values(array_filter(
            ['cover_image', 'show_cta_button', 'cta_button_text', 'views_count'],
            fn (string $col) => Schema::hasColumn('resource_articles', $col)
        ));
        if ($drops !== []) {
            Schema::table('resource_articles', function (Blueprint $table) use ($drops) {
                $table->dropColumn($drops);
            });
        }
    }
};
