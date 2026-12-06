<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * وصف العقد وشروطه نصوص قانونية طويلة؛ نوع TEXT في MySQL محدود بـ 65,535 بايت
 * أي ما يقارب 21 ألف حرف عربي فقط (3 بايت للحرف)، وتجاوزه يُفشل الحفظ في الوضع الصارم.
 * LONGTEXT يرفع الحد عملياً بلا سقف. SQLite/PostgreSQL بلا حد أصلاً.
 */
return new class extends Migration
{
    private const COLUMNS = ['description', 'terms'];

    public function up(): void
    {
        if (! Schema::hasTable('contracts')) {
            return;
        }

        if (! $this->isMysql()) {
            return;
        }

        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('contracts', $column)) {
                DB::statement("ALTER TABLE `contracts` MODIFY `{$column}` LONGTEXT NULL");
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('contracts') || ! $this->isMysql()) {
            return;
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('contracts', $column)) {
                continue;
            }

            // لا نضيّق العمود إن كان يحتوي نصوصاً أطول من سعة TEXT (يمنع فقدان بيانات).
            $tooLong = (int) DB::table('contracts')
                ->whereRaw("LENGTH(`{$column}`) > 65000")
                ->count();

            if ($tooLong === 0) {
                DB::statement("ALTER TABLE `contracts` MODIFY `{$column}` TEXT NULL");
            }
        }
    }

    private function isMysql(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
