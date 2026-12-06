<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KPI permissions: module «kpis» + slugs kpis.* (ظهور منفصل في إدارة الصلاحيات).
 * يحدّث الصفوف الحالية دون تغيير معرفات الصلاحيات (روابط الأدوار تبقى صحيحة).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> */
    private array $map = [
        'hr.kpis.view' => ['kpis.view', 'kpis', 'View KPIs', 'عرض مؤشرات الأداء'],
        'hr.kpis.create' => ['kpis.create', 'kpis', 'Create KPIs', 'إنشاء مؤشرات أداء'],
        'hr.kpis.edit' => ['kpis.edit', 'kpis', 'Edit KPIs', 'تعديل مؤشرات الأداء'],
        'hr.kpis.delete' => ['kpis.delete', 'kpis', 'Delete KPIs', 'حذف مؤشرات الأداء'],
        'hr.kpis.manage' => ['kpis.manage', 'kpis', 'Manage KPIs', 'إدارة مؤشرات الأداء'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->map as $oldSlug => [$newSlug, $module, $name, $nameAr]) {
            $existsNew = DB::table('permissions')->where('slug', $newSlug)->exists();
            $oldRow = DB::table('permissions')->where('slug', $oldSlug)->first();
            if ($oldRow === null) {
                continue;
            }
            if ($existsNew) {
                $newRow = DB::table('permissions')->where('slug', $newSlug)->first();
                if ($newRow !== null) {
                    $oldRoleIds = DB::table('role_permission')->where('permission_id', $oldRow->id)->pluck('role_id');
                    foreach ($oldRoleIds as $rid) {
                        $dup = DB::table('role_permission')
                            ->where('role_id', $rid)
                            ->where('permission_id', $newRow->id)
                            ->exists();
                        if (! $dup) {
                            DB::table('role_permission')->insert([
                                'role_id' => $rid,
                                'permission_id' => $newRow->id,
                            ]);
                        }
                    }
                }
                DB::table('role_permission')->where('permission_id', $oldRow->id)->delete();
                if (Schema::hasTable('user_permission_overrides')) {
                    DB::table('user_permission_overrides')->where('permission_id', $oldRow->id)->delete();
                }
                DB::table('permissions')->where('id', $oldRow->id)->delete();

                continue;
            }
            DB::table('permissions')->where('id', $oldRow->id)->update([
                'slug' => $newSlug,
                'module' => $module,
                'name' => $name,
                'name_ar' => $nameAr,
                'description' => "Permission to {$newSlug} in kpis module",
                'description_ar' => "صلاحية {$nameAr} في وحدة kpis",
            ]);
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'permissions')) {
            $slugReplacements = [];
            foreach ($this->map as $old => [$new]) {
                $slugReplacements[$old] = $new;
            }
            foreach (DB::table('users')->whereNotNull('permissions')->select('id', 'permissions')->cursor() as $row) {
                $decoded = json_decode($row->permissions ?? '[]', true);
                if (! is_array($decoded)) {
                    continue;
                }
                $changed = false;
                foreach ($decoded as $i => $slug) {
                    if (! is_string($slug)) {
                        continue;
                    }
                    $base = ltrim($slug, '!');
                    $neg = str_starts_with($slug, '!');
                    if (isset($slugReplacements[$base])) {
                        $decoded[$i] = ($neg ? '!' : '').$slugReplacements[$base];
                        $changed = true;
                    }
                }
                if ($changed) {
                    DB::table('users')->where('id', $row->id)->update([
                        'permissions' => json_encode(array_values($decoded)),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->map as $oldSlug => [$newSlug, $module, $name, $nameAr]) {
            $row = DB::table('permissions')->where('slug', $newSlug)->first();
            if ($row === null) {
                continue;
            }
            DB::table('permissions')->where('id', $row->id)->update([
                'slug' => $oldSlug,
                'module' => 'hr',
                'name' => $name,
                'name_ar' => $nameAr,
                'description' => "Permission to {$oldSlug} in hr module",
                'description_ar' => "صلاحية {$nameAr} في وحدة hr",
            ]);
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'permissions')) {
            $reverse = [];
            foreach ($this->map as $old => [$new]) {
                $reverse[$new] = $old;
            }
            foreach (DB::table('users')->whereNotNull('permissions')->select('id', 'permissions')->cursor() as $row) {
                $decoded = json_decode($row->permissions ?? '[]', true);
                if (! is_array($decoded)) {
                    continue;
                }
                $changed = false;
                foreach ($decoded as $i => $slug) {
                    if (! is_string($slug)) {
                        continue;
                    }
                    $base = ltrim($slug, '!');
                    $neg = str_starts_with($slug, '!');
                    if (isset($reverse[$base])) {
                        $decoded[$i] = ($neg ? '!' : '').$reverse[$base];
                        $changed = true;
                    }
                }
                if ($changed) {
                    DB::table('users')->where('id', $row->id)->update([
                        'permissions' => json_encode(array_values($decoded)),
                    ]);
                }
            }
        }
    }
};
