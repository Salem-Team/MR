<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** شاشات الموظفين والاستيراد تقبل on_leave وterminated والعمود كان يرفضهما فيفشل الحفظ. */
    public function up(): void
    {
        match (DB::getDriverName()) {
            // القيم الجديدة في آخر القائمة: لا يعيد MySQL بناء الجدول
            'mysql', 'mariadb' => DB::statement("ALTER TABLE users MODIFY status ENUM('active', 'inactive', 'suspended', 'on_leave', 'terminated') NOT NULL DEFAULT 'active'"),
            'pgsql' => DB::unprepared("ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check; ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active', 'inactive', 'suspended', 'on_leave', 'terminated'))"),
            default => null, // SQLite: القيد سقط مع إعادة بناء الجدول في migrations سابقة
        };
    }

    /** التراجع يفشل أو يفقد الحالة لو خُزّنت إحدى القيمتين. */
    public function down(): void {}
};
