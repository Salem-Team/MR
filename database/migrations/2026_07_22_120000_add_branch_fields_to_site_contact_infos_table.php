<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_contact_infos', function (Blueprint $table) {
            if (! Schema::hasColumn('site_contact_infos', 'slug')) {
                $table->string('slug', 120)->nullable()->after('label');
            }
            if (! Schema::hasColumn('site_contact_infos', 'locality')) {
                $table->string('locality', 120)->nullable()->after('slug');
            }
            if (! Schema::hasColumn('site_contact_infos', 'governorate')) {
                $table->string('governorate', 120)->nullable()->after('locality');
            }
            if (! Schema::hasColumn('site_contact_infos', 'telephone')) {
                $table->string('telephone', 40)->nullable()->after('governorate');
            }
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE site_contact_infos MODIFY value TEXT NOT NULL');
            DB::statement('ALTER TABLE site_contact_infos MODIFY value_extra VARCHAR(2000) NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE site_contact_infos ALTER COLUMN value TYPE TEXT');
            DB::statement('ALTER TABLE site_contact_infos ALTER COLUMN value_extra TYPE VARCHAR(2000)');
        }

        try {
            Schema::table('site_contact_infos', function (Blueprint $table) {
                $table->unique('slug');
            });
        } catch (\Throwable) {
            // Index may already exist.
        }
    }

    public function down(): void
    {
        try {
            Schema::table('site_contact_infos', function (Blueprint $table) {
                $table->dropUnique(['slug']);
            });
        } catch (\Throwable) {
        }

        Schema::table('site_contact_infos', function (Blueprint $table) {
            foreach (['slug', 'locality', 'governorate', 'telephone'] as $col) {
                if (Schema::hasColumn('site_contact_infos', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE site_contact_infos MODIFY value VARCHAR(255) NOT NULL');
            DB::statement('ALTER TABLE site_contact_infos MODIFY value_extra VARCHAR(500) NULL');
        }
    }
};
