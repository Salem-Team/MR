<?php

use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * يربط كل مستخدم بلا أي دور في user_role بالدور المطابق لعمود users.role.
 * لا يمنح صلاحيات جديدة: العمود القديم يمنحها بنفس الـ slug أصلاً.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_role')->insertUsing(
            ['user_id', 'role_id', 'assigned_at'],
            DB::table('users')
                ->join('roles', 'roles.slug', '=', 'users.role')
                ->whereNull('users.deleted_at')
                ->whereNull('roles.deleted_at')
                ->whereNotExists(fn ($q) => $q->from('user_role')->whereColumn('user_role.user_id', 'users.id'))
                ->select('users.id', 'roles.id', DB::raw('CURRENT_TIMESTAMP'))
        );
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        // لا نفك الربط: لا يمكن تمييز ما أضفناه عمّا أُسند لاحقاً.
    }
};
