<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BranchesAndCustodiesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // حذف البيانات القديمة إذا كانت موجودة (خارج transaction لأن truncate ينهيها)
        $this->command->info('تنظيف البيانات القديمة...');
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table('custody_expenses')->truncate();
        DB::table('custody_documents')->truncate();
        if (\Illuminate\Support\Facades\Schema::hasTable('custody_project')) {
            DB::table('custody_project')->truncate();
        }
        DB::table('custodies')->truncate();
        DB::table('branches')->truncate();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        DB::beginTransaction();
        try {
            // 1. إنشاء فروع
            $this->command->info('إنشاء فروع...');
            $branches = $this->createBranches();

            // 2. ربط بعض المستخدمين بالفروع
            $this->command->info('ربط المستخدمين بالفروع...');
            $this->assignUsersToBranches($branches);

            // 3. إنشاء عهد مالية
            $this->command->info('إنشاء عهد مالية...');
            $this->createCustodies($branches);

            DB::commit();
            $this->command->info('تم إنشاء بيانات الفروع والعهد المالية بنجاح!');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('حدث خطأ أثناء إنشاء البيانات: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * إنشاء فروع
     */
    private function createBranches(): array
    {
        $branches = [
            [
                'name' => 'الفرع الرئيسي - القاهرة',
                'code' => 'BR-001',
                'description' => 'الفرع الرئيسي - القاهرة',
                'address' => 'القاهرة، مصر - الدقي - شارع التحرير',
                'phone' => '0223456789',
                'email' => 'cairo@mohaseba-office.com',
                'manager_name' => 'مدير النظام',
                'is_active' => true,
                'notes' => 'الفرع الرئيسي - إدارة ومُراجعة',
            ],
            [
                'name' => 'فرع الإسكندرية',
                'code' => 'BR-002',
                'description' => 'فرع الإسكندرية',
                'address' => 'الإسكندرية، مصر - سموحة - شارع 14',
                'phone' => '0345678901',
                'email' => 'alex@mohaseba-office.com',
                'manager_name' => 'محمد علي',
                'is_active' => true,
                'notes' => 'فرع الإسكندرية',
            ],
            [
                'name' => 'فرع الجيزة',
                'code' => 'BR-003',
                'description' => 'فرع الجيزة',
                'address' => 'الجيزة، مصر - الدقي - برج المحاسبة',
                'phone' => '0234567890',
                'email' => 'giza@mohaseba-office.com',
                'manager_name' => 'خالد أحمد',
                'is_active' => true,
                'notes' => 'فرع الجيزة',
            ],
            [
                'name' => 'فرع مدينة نصر',
                'code' => 'BR-004',
                'description' => 'فرع مدينة نصر',
                'address' => 'القاهرة، مصر - مدينة نصر - المنطقة الأولى',
                'phone' => '0245678901',
                'email' => 'nasr@mohaseba-office.com',
                'manager_name' => 'سعد عبدالله',
                'is_active' => true,
                'notes' => 'فرع مدينة نصر',
            ],
        ];

        $createdBranches = [];
        foreach ($branches as $branchData) {
            // محاولة ربط مدير إذا كان موجوداً
            $manager = User::where('name', 'like', '%'.$branchData['manager_name'].'%')
                ->orWhere('name', 'like', '%'.explode(' ', $branchData['manager_name'])[0].'%')
                ->first();

            if ($manager) {
                $branchData['manager_id'] = $manager->id;
            }

            // استخدام firstOrCreate لتجنب التكرار
            $branch = Branch::firstOrCreate(
                ['code' => $branchData['code']],
                $branchData
            );

            // إذا كان موجوداً، نحدثه
            if (! $branch->wasRecentlyCreated) {
                $branch->update($branchData);
            }

            $createdBranches[] = $branch;
        }

        return $createdBranches;
    }

    /**
     * ربط بعض المستخدمين بالفروع
     */
    private function assignUsersToBranches(array $branches): void
    {
        $users = User::where('status', 'active')->get();

        if ($users->isEmpty() || empty($branches)) {
            return;
        }

        $usersPerBranch = ceil($users->count() / count($branches));
        $userIndex = 0;

        foreach ($branches as $branch) {
            $assigned = 0;
            while ($assigned < $usersPerBranch && $userIndex < $users->count()) {
                $users[$userIndex]->update(['branch_id' => $branch->id]);
                $userIndex++;
                $assigned++;
            }
        }
    }

    /**
     * إنشاء عهد مالية
     */
    private function createCustodies(array $branches): void
    {
        $users = User::where('status', 'active')->get();

        if ($users->isEmpty()) {
            $this->command->warn('لا يوجد مستخدمين نشطين. سيتم إنشاء عهد بدون موظفين.');

            return;
        }

        $custodies = [
            [
                'amount' => 40000.00,
                'purpose' => 'عهدة مصروفات ملف مراجعة سنوية',
                'status' => 'approved',
                'deduct_from_project' => true,
                'expenses' => [
                    [
                        'amount' => 15000.00,
                        'description' => 'أتعاب مراجع خارجي',
                        'expense_date' => now()->subDays(10),
                    ],
                    [
                        'amount' => 8000.00,
                        'description' => 'برامج محاسبية وتراخيص',
                        'expense_date' => now()->subDays(8),
                    ],
                    [
                        'amount' => 5000.00,
                        'description' => 'نقل ومواصلات ميدان',
                        'expense_date' => now()->subDays(5),
                    ],
                ],
            ],
            [
                'amount' => 25000.00,
                'purpose' => 'عهدة مصروفات عميل - إعداد قوائم مالية',
                'status' => 'pending_admin_approval',
                'deduct_from_project' => false,
                'expenses' => [],
            ],
            [
                'amount' => 30000.00,
                'purpose' => 'عهدة ملف إقرار ضريبي',
                'status' => 'pending_accountant_approval',
                'deduct_from_project' => true,
                'expenses' => [],
            ],
            [
                'amount' => 20000.00,
                'purpose' => 'مصروفات عميل - استشارة ضريبية',
                'status' => 'approved',
                'deduct_from_project' => false,
                'expenses' => [
                    [
                        'amount' => 12000.00,
                        'description' => 'أتعاب استشارة ضريبية',
                        'expense_date' => now()->subDays(3),
                    ],
                ],
            ],
            [
                'amount' => 35000.00,
                'purpose' => 'عهدة ملف تدقيق داخلي',
                'status' => 'closed',
                'deduct_from_project' => true,
                'expenses' => [
                    [
                        'amount' => 20000.00,
                        'description' => 'قرطاسية ومستلزمات مكتب',
                        'expense_date' => now()->subDays(15),
                    ],
                    [
                        'amount' => 10000.00,
                        'description' => 'مصروفات نقل وزيارات ميدانية',
                        'expense_date' => now()->subDays(12),
                    ],
                    [
                        'amount' => 5000.00,
                        'description' => 'مصروفات إضافية',
                        'expense_date' => now()->subDays(8),
                    ],
                ],
            ],
            [
                'amount' => 15000.00,
                'purpose' => 'مصروفات عميل - إقرار ضريبي مفرد',
                'status' => 'settled',
                'deduct_from_project' => false,
                'expenses' => [
                    [
                        'amount' => 15000.00,
                        'description' => 'أتعاب إعداد إقرار ضريبي',
                        'expense_date' => now()->subDays(20),
                    ],
                ],
            ],
        ];

        foreach ($custodies as $index => $custodyData) {
            $employee = $users->random();
            $branch = ! empty($branches) ? $branches[array_rand($branches)] : null;

            // إنشاء العهدة (سيتم توليد الكود تلقائياً)
            $custody = Custody::create([
                'payment_method' => 'cash',
                'code' => 'CUST-'.now()->format('Y').'-'.str_pad($index + 1, 4, '0', STR_PAD_LEFT),
                'amount' => $custodyData['amount'],
                'employee_id' => $employee->id,
                'branch_id' => $branch?->id,
                'purpose' => $custodyData['purpose'],
                'status' => $custodyData['status'],
                'deduct_from_project' => false,
                'created_by' => $users->random()->id,
            ]);

            // إذا كانت معتمدة من المحاسب
            if (in_array($custodyData['status'], ['pending_admin_approval', 'approved', 'closed', 'settled'])) {
                $accountant = $users->where('role', 'accountant')->first() ?? $users->random();
                $custody->update([
                    'accountant_approved_by' => $accountant->id,
                    'accountant_approved_at' => now()->subDays(rand(5, 15)),
                ]);
            }

            // إذا كانت معتمدة من الأدمن
            if (in_array($custodyData['status'], ['approved', 'closed', 'settled'])) {
                $admin = $users->where('role', 'admin')->first() ?? $users->random();
                $custody->update([
                    'admin_approved_by' => $admin->id,
                    'admin_approved_at' => now()->subDays(rand(3, 10)),
                ]);
            }

            // إضافة المصروفات
            foreach ($custodyData['expenses'] as $expenseData) {
                CustodyExpense::create([
                    'payment_method' => 'cash',
                    'custody_id' => $custody->id,
                    'type' => 'expenses',
                    'expense_category' => 'other',
                    'amount' => $expenseData['amount'],
                    'description' => $expenseData['description'],
                    'expense_date' => $expenseData['expense_date'],
                    'created_by' => $employee->id,
                ]);
            }

            // تحديث إجمالي المصروفات
            $custody->updateTotalExpenses();

            // إذا كانت مغلقة أو مسواة
            if (in_array($custodyData['status'], ['closed', 'settled'])) {
                $custody->update(['status' => 'closed']);
            }

            // إذا كانت مسواة
            if ($custodyData['status'] === 'settled') {
                $accountant = $users->where('role', 'accountant')->first() ?? $users->random();
                $admin = $users->where('role', 'admin')->first() ?? $users->random();

                $custody->update([
                    'status' => 'settled',
                    'settled_by_accountant' => $accountant->id,
                    'settled_by_manager' => $admin->id,
                    'settled_at' => now()->subDays(rand(1, 5)),
                    'settlement_notes' => 'تم التسوية بنجاح',
                ]);
            }
        }
    }
}
