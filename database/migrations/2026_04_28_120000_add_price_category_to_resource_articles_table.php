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
            if (! Schema::hasColumn('resource_articles', 'category')) {
                $table->string('category', 80)->nullable()->after('cover_image');
            }
            if (! Schema::hasColumn('resource_articles', 'tags')) {
                $table->string('tags', 400)->nullable()->after('category');
            }
            if (! Schema::hasColumn('resource_articles', 'is_free')) {
                $table->boolean('is_free')->default(true)->after('tags');
            }
            if (! Schema::hasColumn('resource_articles', 'price')) {
                $table->decimal('price', 10, 2)->nullable()->after('is_free');
            }
            if (! Schema::hasColumn('resource_articles', 'price_currency')) {
                $table->string('price_currency', 10)->default('EGP')->after('price');
            }
            if (! Schema::hasColumn('resource_articles', 'price_label')) {
                $table->string('price_label', 120)->nullable()->after('price_currency');
            }
        });

        Schema::table('resource_articles', function (Blueprint $table) {
            if (! Schema::hasIndex('resource_articles', 'idx_resource_articles_category')) {
                $table->index('category', 'idx_resource_articles_category');
            }
            if (! Schema::hasIndex('resource_articles', 'idx_resource_articles_is_free')) {
                $table->index('is_free', 'idx_resource_articles_is_free');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('resource_articles')) {
            return;
        }

        Schema::table('resource_articles', function (Blueprint $table) {
            if (Schema::hasIndex('resource_articles', 'idx_resource_articles_category')) {
                $table->dropIndex('idx_resource_articles_category');
            }
            if (Schema::hasIndex('resource_articles', 'idx_resource_articles_is_free')) {
                $table->dropIndex('idx_resource_articles_is_free');
            }
        });

        $drops = array_values(array_filter(
            ['category', 'tags', 'is_free', 'price', 'price_currency', 'price_label'],
            fn (string $col) => Schema::hasColumn('resource_articles', $col)
        ));
        if ($drops !== []) {
            Schema::table('resource_articles', function (Blueprint $table) use ($drops) {
                $table->dropColumn($drops);
            });
        }
    }
};
