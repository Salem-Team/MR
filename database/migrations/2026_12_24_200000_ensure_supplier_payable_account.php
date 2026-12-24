<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // دفاتر قائمة بلا حساب موردين: استلام أمر التوريد كان يسقط 500 (هجرة 2026_12_22 افترضت وجوده)
        $chart = DB::table('chart_of_accounts');
        if (! (clone $chart)->exists() || (clone $chart)->where('account_type', 'liabilities')->where('account_code', 'like', '2100%')->exists()) {
            return;
        }
        $chart->insert([
            'tenant_id' => DB::table('chart_of_accounts')->where('account_code', '1400')->value('tenant_id'),
            'account_code' => '2100', 'account_name' => 'الموردين / الذمم الدائنة', 'account_type' => 'liabilities',
            'normal_balance' => 'Credit', 'is_active' => true, 'opening_balance' => 0, 'current_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // لا حذف: قد تكون قيود مرحّلة على الحساب
    }
};
