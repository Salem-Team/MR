<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** العهد والصندوق الصغير يحتاجان 1300 و5200، وبعض الأدلة أُنشئت بدونهما. */
return new class extends Migration
{
    public function up(): void
    {
        // دليل فارغ = تنصيب جديد، ويتولاه الـ seeder
        if (! DB::table('chart_of_accounts')->exists()) {
            return;
        }

        foreach ([
            ['1300', 'عهدة موظفين / سلف', 'assets'],
            ['5200', 'مصروفات عامة', 'expenses'],
        ] as [$code, $name, $type]) {
            $exists = DB::table('chart_of_accounts')
                ->where('account_code', $code)
                ->orWhere(fn ($q) => $q->where('account_type', $type)->where('account_code', 'like', $code.'%'))
                ->exists();
            if ($exists) {
                continue;
            }

            // tenant_id فارغ: الحساب متاح لكل الشركات مثل باقي الحسابات الأساسية
            DB::table('chart_of_accounts')->insert([
                'account_code' => $code, 'account_name' => $name, 'account_type' => $type,
                'normal_balance' => 'Debit', 'is_active' => true,
                'opening_balance' => 0, 'current_balance' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // لا حذف: قد تكون عليهما قيود
    }
};
