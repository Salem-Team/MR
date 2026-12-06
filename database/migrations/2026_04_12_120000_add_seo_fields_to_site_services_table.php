<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SEO fields for public /services/{slug} pages + backfill Latin slugs (Arabic titles do not slug well).
     */
    public function up(): void
    {
        if (Schema::hasTable('site_services')) {
            if (! Schema::hasColumn('site_services', 'meta_title')) {
                Schema::table('site_services', function (Blueprint $table) {
                    $table->string('meta_title', 255)->nullable()->after('description');
                });
            }
            if (! Schema::hasColumn('site_services', 'meta_description')) {
                Schema::table('site_services', function (Blueprint $table) {
                    $after = Schema::hasColumn('site_services', 'meta_title') ? 'meta_title' : 'description';

                    $table->string('meta_description', 320)->nullable()->after($after);
                });
            }
        }

        if (! Schema::hasTable('site_services')) {
            return;
        }

        $titleToSlug = [
            'إعداد القوائم المالية' => 'financial-statements',
            'مراجعة الحسابات' => 'audit',
            'الإقرارات الضريبية' => 'tax-returns',
            'الاستشارات المالية' => 'financial-advisory',
            'تأسيس الشركات' => 'company-incorporation',
            'إدارة الحسابات' => 'accounting-management',
        ];

        $rows = DB::table('site_services')->select('id', 'title', 'slug')->get();
        foreach ($rows as $row) {
            $slug = $row->slug;
            if (empty($slug) && isset($titleToSlug[$row->title])) {
                $slug = $titleToSlug[$row->title];
            }
            if (empty($slug) && ! empty($row->title)) {
                $slug = 'service-'.$row->id;
            }
            if (empty($slug)) {
                continue;
            }

            $unique = $slug;
            $n = 2;
            while (DB::table('site_services')->where('slug', $unique)->where('id', '!=', $row->id)->exists()) {
                $unique = $slug.'-'.$n;
                $n++;
            }

            DB::table('site_services')->where('id', $row->id)->update([
                'slug' => $unique,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('site_services')) {
            return;
        }

        $drop = [];
        if (Schema::hasColumn('site_services', 'meta_title')) {
            $drop[] = 'meta_title';
        }
        if (Schema::hasColumn('site_services', 'meta_description')) {
            $drop[] = 'meta_description';
        }
        if ($drop === []) {
            return;
        }

        Schema::table('site_services', function (Blueprint $table) use ($drop) {
            $table->dropColumn($drop);
        });
    }
};
