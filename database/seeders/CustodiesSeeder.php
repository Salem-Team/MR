<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سيدر العهد المالية حسب السكيمة والشكل الجديد.
 * - العهد مرتبطة بالموظف فقط (لا عميل ولا مشروع).
 * - given_at: تاريخ ووقت إعطاء العهدة للموظف.
 * - renewed_at: تاريخ ووقت آخر تجديد.
 * - مصروفات مصنفة: رسوم (fees)، مواصلات (transportation)، أخرى (other).
 */
class CustodiesSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->command) {
            $this->command->info('مسح بيانات العهد القديمة...');
        }

        Schema::disableForeignKeyConstraints();
        DB::table('custody_expenses')->truncate();
        DB::table('custody_documents')->truncate();
        if (Schema::hasTable('custody_project')) {
            DB::table('custody_project')->truncate();
        }
        DB::table('custodies')->truncate();
        Schema::enableForeignKeyConstraints();

        DB::beginTransaction();
        try {
            $this->createCustodies();
            DB::commit();
            if ($this->command) {
                $this->command->info('تم إنشاء بيانات العهد بنجاح (سكيمة جديدة - عهد بالموظف فقط).');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($this->command) {
                $this->command->error('خطأ: '.$e->getMessage());
            }
            throw $e;
        }
    }

    private function createCustodies(): void
    {
        $employees = User::where('status', 'active')->orderBy('id')->get();
        $branches = Branch::where('is_active', true)->get();

        if ($employees->isEmpty()) {
            if ($this->command) {
                $this->command->warn('لا يوجد موظفين نشطين. أضف مستخدمين أولاً.');
            }

            return;
        }

        $admin = User::where('status', 'active')->whereIn('role', ['superadmin', 'admin'])->first()
            ?? User::where('status', 'active')->first();
        $accountant = User::where('status', 'active')->where('role', 'accountant')->first()
            ?? $admin;

        $now = now();
        $seq = 0;

        // أوصاف أغراض العهدة (شكل جديد - تركيز على الموظف)
        $purposes = [
            'عهدة تشغيلية - مصروفات رسوم ومواصلات ومستلزمات عمل',
            'عهدة مصروفات ميدانية ومواصلات',
            'عهدة رسوم معاملات ودمغات ومواصلات',
            'عهدة تشغيلية للموظف - رسوم، مواصلات، أخرى',
        ];

        // توزيع الحالات: معتمدة، مغلقة، مسواة، في انتظار
        $statusWeights = [
            'approved' => 3,
            'closed' => 2,
            'settled' => 2,
            'pending_admin_approval' => 1,
            'pending_accountant_approval' => 1,
        ];
        $statusList = [];
        foreach ($statusWeights as $s => $w) {
            for ($i = 0; $i < $w; $i++) {
                $statusList[] = $s;
            }
        }

        $maxEmployees = min($employees->count(), 12);
        for ($idx = 0; $idx < $maxEmployees; $idx++) {
            $employee = $employees[$idx];
            $branch = $branches->isNotEmpty() ? $branches->random() : null;
            $seq++;

            // تاريخ الإعطاء: خلال آخر شهرين، بوقت محدد
            $givenAt = $now->copy()->subDays(rand(10, 55))->setTime(rand(9, 14), rand(0, 59), 0);
            // تاريخ التجديد: لقرابة نصف العهد
            $renewedAt = $idx % 2 === 0
                ? $now->copy()->subDays(rand(3, 25))->setTime(rand(10, 16), rand(0, 59), 0)
                : null;

            $amount = (float) [12000, 15000, 20000, 25000, 30000, 35000][array_rand([12000, 15000, 20000, 25000, 30000, 35000])];
            $status = $statusList[array_rand($statusList)];

            $custody = Custody::create([
                'payment_method' => 'cash',
                'code' => 'CUST-'.$now->year.'-'.str_pad($seq, 4, '0', STR_PAD_LEFT),
                'amount' => $amount,
                'employee_id' => $employee->id,
                'branch_id' => $branch?->id,
                'project_id' => null,
                'client_id' => null,
                'purpose' => $purposes[array_rand($purposes)],
                'notes' => $idx % 3 === 0 ? 'ملاحظة: متابعة الصرف حسب التصنيف (رسوم / مواصلات / أخرى).' : null,
                'status' => $status,
                'deduct_from_project' => false,
                'created_by' => $admin->id,
                'given_at' => $givenAt,
                'renewed_at' => $renewedAt,
            ]);

            if (in_array($status, ['pending_admin_approval', 'approved', 'closed', 'settled'])) {
                $custody->update([
                    'accountant_approved_by' => $accountant->id,
                    'accountant_approved_at' => $givenAt->copy()->addHours(rand(1, 3)),
                ]);
            }
            if (in_array($status, ['approved', 'closed', 'settled'])) {
                $custody->update([
                    'admin_approved_by' => $admin->id,
                    'admin_approved_at' => $custody->accountant_approved_at?->copy()->addHours(rand(1, 2)) ?? $givenAt->copy()->addDay(),
                ]);
            }

            // مصروفات بالتصنيف الجديد: رسوم، مواصلات، أخرى
            $expensesData = $this->buildExpensesForCustody($custody, $employee->id);
            foreach ($expensesData as $row) {
                CustodyExpense::create([
                    'payment_method' => 'cash',
                    'custody_id' => $custody->id,
                    'type' => $row['type'],
                    'expense_category' => $row['expense_category'],
                    'amount' => $row['amount'],
                    'description' => $row['description'],
                    'expense_date' => $row['expense_date'],
                    'client_id' => null,
                    'created_by' => $employee->id,
                ]);
            }

            $custody->updateTotalExpenses();

            if ($status === 'settled') {
                $custody->update([
                    'status' => 'settled',
                    'settled_by_accountant' => $accountant->id,
                    'settled_by_manager' => $admin->id,
                    'settled_at' => $now->copy()->subDays(rand(1, 7)),
                    'settlement_notes' => 'تم التسوية ومطابقة الصرف (رسوم، مواصلات، أخرى).',
                ]);
            }
        }
    }

    /**
     * مصروفات حسب السكيمة الجديدة: رسوم، مواصلات، أخرى
     */
    private function buildExpensesForCustody(Custody $custody, int $createdBy): array
    {
        if (! in_array($custody->status, ['approved', 'closed', 'settled'])) {
            return [];
        }

        $base = $custody->given_at ?? $custody->created_at ?? now();
        $list = [];

        // --- رسوم (fees) ---
        $list[] = [
            'type' => 'fees',
            'expense_category' => 'fees',
            'amount' => 1500.00,
            'description' => 'رسوم معاملات ودمغات',
            'expense_date' => $base->copy()->subDays(rand(5, 18)),
        ];
        $list[] = [
            'type' => 'fees',
            'expense_category' => 'fees',
            'amount' => 800.00,
            'description' => 'رسوم إدارية',
            'expense_date' => $base->copy()->subDays(rand(3, 12)),
        ];
        $list[] = [
            'type' => 'fees',
            'expense_category' => 'fees',
            'amount' => 600.00,
            'description' => 'رسوم خدمات',
            'expense_date' => $base->copy()->subDays(rand(2, 10)),
        ];

        // --- مواصلات (transportation) ---
        $list[] = [
            'type' => 'expenses',
            'expense_category' => 'transportation',
            'amount' => 450.00,
            'description' => 'مواصلات - تكسي اجتماع',
            'expense_date' => $base->copy()->subDays(rand(2, 12)),
        ];
        $list[] = [
            'type' => 'expenses',
            'expense_category' => 'transportation',
            'amount' => 320.00,
            'description' => 'مواصلات - أوبر',
            'expense_date' => $base->copy()->subDays(rand(1, 9)),
        ];
        $list[] = [
            'type' => 'expenses',
            'expense_category' => 'transportation',
            'amount' => 180.00,
            'description' => 'مواصلات - مترو/أتوبيس',
            'expense_date' => $base->copy()->subDays(rand(1, 7)),
        ];

        // --- أخرى (other) ---
        $list[] = [
            'type' => 'expenses',
            'expense_category' => 'other',
            'amount' => 600.00,
            'description' => 'مستلزمات مكتبية',
            'expense_date' => $base->copy()->subDays(rand(4, 14)),
        ];
        $list[] = [
            'type' => 'expenses',
            'expense_category' => 'other',
            'amount' => 250.00,
            'description' => 'ضيافة اجتماع',
            'expense_date' => $base->copy()->subDays(rand(1, 8)),
        ];
        $list[] = [
            'type' => 'expenses',
            'expense_category' => 'other',
            'amount' => 400.00,
            'description' => 'طباعة ومستندات',
            'expense_date' => $base->copy()->subDays(rand(3, 11)),
        ];

        shuffle($list);
        $total = 0.0;
        $max = round($custody->amount * 0.88, 2);
        $out = [];
        foreach ($list as $e) {
            if ($total + $e['amount'] <= $max) {
                $out[] = $e;
                $total += $e['amount'];
            }
        }

        return $out;
    }
}
