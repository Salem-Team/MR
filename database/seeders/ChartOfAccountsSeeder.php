<?php

namespace Database\Seeders;

use App\Models\Finance\ChartOfAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChartOfAccountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * إنشاء دليل حسابات افتراضي (أصول، خصوم، حقوق ملكية، إيرادات، مصروفات)
     */
    public function run(): void
    {
        $defaults = [
            ['account_code' => '1100', 'account_name' => 'النقدية', 'account_type' => 'assets', 'normal_balance' => 'Debit'],
            ['account_code' => '1200', 'account_name' => 'العملاء / الذمم المدينة', 'account_type' => 'assets', 'normal_balance' => 'Debit'],
            ['account_code' => '1300', 'account_name' => 'عهدة موظفين / سلف', 'account_type' => 'assets', 'normal_balance' => 'Debit'],
            ['account_code' => '1400', 'account_name' => 'المخزون', 'account_type' => 'assets', 'normal_balance' => 'Debit'],
            ['account_code' => '2100', 'account_name' => 'الموردين / الذمم الدائنة', 'account_type' => 'liabilities', 'normal_balance' => 'Credit'],
            ['account_code' => '2400', 'account_name' => 'التأمينات الاجتماعية والطبية المستحقة', 'account_type' => 'liabilities', 'normal_balance' => 'Credit'],
            ['account_code' => '3100', 'account_name' => 'حقوق الملكية', 'account_type' => 'equity', 'normal_balance' => 'Credit'],
            ['account_code' => '4100', 'account_name' => 'إيرادات المبيعات', 'account_type' => 'revenue', 'normal_balance' => 'Credit'],
            ['account_code' => '5100', 'account_name' => 'مصروف الرواتب', 'account_type' => 'expenses', 'normal_balance' => 'Debit'],
            ['account_code' => '5200', 'account_name' => 'مصروفات عامة', 'account_type' => 'expenses', 'normal_balance' => 'Debit'],
            ['account_code' => '5400', 'account_name' => 'تكلفة مواد المشاريع', 'account_type' => 'expenses', 'normal_balance' => 'Debit'],
            ['account_code' => '5300', 'account_name' => 'مصروف النقل والمواصلات', 'account_type' => 'expenses', 'normal_balance' => 'Debit'],
            ['account_code' => '5800', 'account_name' => 'حصة صاحب العمل في التأمينات', 'account_type' => 'expenses', 'normal_balance' => 'Debit'],
        ];

        $tenantId = null;
        if (Schema::hasColumn('chart_of_accounts', 'tenant_id') && Schema::hasTable('tenants')) {
            $firstTenant = DB::table('tenants')->orderBy('id')->value('id');
            if ($firstTenant !== null) {
                $tenantId = (int) $firstTenant;
            }
        }

        foreach ($defaults as $row) {
            $values = [
                'account_name' => $row['account_name'],
                'account_type' => $row['account_type'],
                'normal_balance' => $row['normal_balance'],
                'is_active' => true,
                'opening_balance' => 0,
                'current_balance' => 0,
            ];
            if ($tenantId !== null) {
                $values['tenant_id'] = $tenantId;
            }

            ChartOfAccount::updateOrCreate(
                ['account_code' => $row['account_code']],
                $values
            );
        }
    }
}
