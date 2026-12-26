<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Department;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Finance\Reconciliation;
use App\Models\Project;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class FinanceDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('🌱 Starting Finance Demo Data Seeding...');

        $user = User::where('role', 'superadmin')->first() ?? User::first();
        if (! $user) {
            $this->command->error('❌ No users found. Please create a user first.');

            return;
        }

        // 1. Create Fiscal Periods
        $this->command->info('📅 Creating Fiscal Periods...');
        $this->createFiscalPeriods($user);

        // 2. Get or Create Chart of Accounts
        $this->command->info('📊 Ensuring Chart of Accounts exist...');
        $accounts = $this->ensureChartOfAccounts();

        // 3. Get or Create Bank Accounts
        $this->command->info('🏦 Ensuring Bank Accounts exist...');
        $bankAccounts = $this->ensureBankAccounts($user);

        // 4. Get Projects and Clients
        $projects = Project::all();
        $clients = Client::all();
        $departments = Department::all();

        // 5. Create Expenses with projects
        $this->command->info('💰 Creating Expenses...');
        $this->createExpenses($user, $projects, $departments, $accounts);

        // 6. Create Invoices
        $this->command->info('🧾 Creating Invoices...');
        $invoices = $this->createInvoices($user, $clients);

        // 7. Create Payments
        $this->command->info('💳 Creating Payments...');
        $this->createPayments($user, $invoices, $clients, $bankAccounts);

        // 8. Create Journal Entries
        $this->command->info('📝 Creating Journal Entries...');
        $this->createJournalEntries($user, $accounts);

        // 9. Create Petty Cash
        $this->command->info('💵 Creating Petty Cash entries...');
        $this->createPettyCash($user);

        // 10. Create Reconciliations
        $this->command->info('🔄 Creating Reconciliations...');
        $this->createReconciliations($user, $bankAccounts, $accounts);

        $this->command->info('✅ Finance Demo Data seeded successfully!');
    }

    private function createFiscalPeriods($user)
    {
        $currentYear = now()->year;
        $currentMonth = now()->month;

        // Create current year periods
        for ($month = 1; $month <= 12; $month++) {
            $startDate = Carbon::create($currentYear, $month, 1);
            $endDate = $startDate->copy()->endOfMonth();

            // Determine status: closed if month is in the past, open if current or future
            $status = $month < $currentMonth ? 'Closed' : 'Open';
            $closedAt = $month < $currentMonth ? $endDate->copy()->addDays(1) : null;
            $closedBy = $month < $currentMonth ? $user->id : null;

            FiscalPeriod::firstOrCreate(
                [
                    'fiscal_year' => $currentYear,
                    'period_number' => $month,
                ],
                [
                    'period_name' => "فترة {$month} - {$currentYear}",
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'status' => $status,
                    'closed_at' => $closedAt,
                    'closed_by' => $closedBy,
                ]
            );
        }

        // Create previous year periods (all closed)
        for ($month = 1; $month <= 12; $month++) {
            $startDate = Carbon::create($currentYear - 1, $month, 1);
            $endDate = $startDate->copy()->endOfMonth();

            FiscalPeriod::firstOrCreate(
                [
                    'fiscal_year' => $currentYear - 1,
                    'period_number' => $month,
                ],
                [
                    'period_name' => "فترة {$month} - ".($currentYear - 1),
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'status' => 'Closed',
                    'closed_at' => $endDate->copy()->addDays(1),
                    'closed_by' => $user->id,
                ]
            );
        }
    }

    private function ensureChartOfAccounts()
    {
        $accounts = ChartOfAccount::all();

        if ($accounts->isEmpty()) {
            $this->command->info('   Creating basic Chart of Accounts...');

            // Create basic chart of accounts
            $basicAccounts = [
                ['account_code' => '1110', 'account_name' => 'Cash', 'account_type' => 'assets', 'normal_balance' => 'Debit'],
                ['account_code' => '4100', 'account_name' => 'Sales Revenue', 'account_type' => 'revenue', 'normal_balance' => 'Credit'],
                ['account_code' => '5210', 'account_name' => 'General Expenses', 'account_type' => 'expenses', 'normal_balance' => 'Debit'],
                ['account_code' => '2110', 'account_name' => 'Accounts Payable', 'account_type' => 'liabilities', 'normal_balance' => 'Credit'],
                ['account_code' => '1130', 'account_name' => 'Inventory', 'account_type' => 'assets', 'normal_balance' => 'Debit'],
            ];

            foreach ($basicAccounts as $accountData) {
                ChartOfAccount::firstOrCreate(
                    ['account_code' => $accountData['account_code']],
                    $accountData
                );
            }

            $accounts = ChartOfAccount::all();
        }

        return [
            'cash' => ChartOfAccount::where('account_code', '1110')->first(),
            'sales' => ChartOfAccount::where('account_code', '4100')->first(),
            'expense' => ChartOfAccount::where('account_code', '5210')->first(),
            'suppliers' => ChartOfAccount::where('account_code', '2110')->first(),
            'inventory' => ChartOfAccount::where('account_code', '1130')->first(),
        ];
    }

    private function ensureBankAccounts($user)
    {
        $bankAccounts = BankAccount::all();

        if ($bankAccounts->isEmpty()) {
            $this->command->info('   Creating basic Bank Accounts...');

            // Create basic bank accounts
            $basicBankAccounts = [
                [
                    'account_name' => 'Main Business Account',
                    'bank_name' => 'National Bank',
                    'account_number' => '123456789',
                    'currency' => 'USD',
                    'balance' => 50000.00,
                    'opening_balance' => 50000.00,
                    'opening_date' => now()->subYear(),
                    'status' => 'active',
                ],
                [
                    'account_name' => 'Savings Account',
                    'bank_name' => 'Commercial Bank',
                    'account_number' => '987654321',
                    'currency' => 'USD',
                    'balance' => 25000.00,
                    'opening_balance' => 25000.00,
                    'opening_date' => now()->subYear(),
                    'status' => 'active',
                ],
            ];

            foreach ($basicBankAccounts as $accountData) {
                BankAccount::firstOrCreate(
                    ['account_number' => $accountData['account_number']],
                    $accountData
                );
            }

            $bankAccounts = BankAccount::all();
        }

        return $bankAccounts;
    }

    private function createExpenses($user, $projects, $departments, $accounts)
    {
        $categories = ['مكتبية', 'سفر', 'معدات', 'صيانة', 'رواتب', 'إيجار', 'مراجعة', 'أخرى'];
        $statuses = ['draft', 'pending', 'approved', 'paid'];
        $descriptions = [
            'شراء مستلزمات مكتبية وقرطاسية',
            'تكلفة السفر والتنقل لزيارات العملاء',
            'صيانة أجهزة المكتب',
            'رواتب الموظفين',
            'إيجار المكتب',
            'أتعاب مراجع خارجي',
            'تراخيص برامج محاسبية',
            'تكلفة الإنترنت والاتصالات',
            'تكلفة الكهرباء والمياه',
            'مصروفات ميدان لملف عميل',
        ];

        $expenses = [];
        $currentPeriod = FiscalPeriod::getCurrentPeriod();

        for ($i = 0; $i < 50; $i++) {
            $category = $categories[array_rand($categories)];
            $status = $statuses[array_rand($statuses)];
            $description = $descriptions[array_rand($descriptions)];

            $expenseDate = now()->subDays(rand(1, 90));
            $project = $projects->isNotEmpty() ? $projects->random() : null;
            $department = $departments->isNotEmpty() ? $departments->random() : null;
            $account = $accounts['expense'] ?? null;

            $approvedAt = null;
            $paidAt = null;
            $approvedBy = null;
            $paidBy = null;

            if (in_array($status, ['approved', 'paid'])) {
                $approvedAt = $expenseDate->copy()->addDays(rand(1, 5));
                $approvedBy = $user->id;
            }

            if ($status === 'paid') {
                $paidAt = $approvedAt->copy()->addDays(rand(1, 10));
                $paidBy = $user->id;
            }

            $amount = rand(100, 50000);
            $receiptNumber = 'EXP-'.now()->format('Y').'-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT);

            $expense = Expense::updateOrCreate(
                ['receipt_number' => $receiptNumber],
                [
                    'created_by' => $user->id,
                    'category' => $category,
                    'description' => $description,
                    'amount' => $amount,
                    'currency' => 'EGP',
                    'status' => $status,
                    'expense_date' => $expenseDate,
                    'notes' => 'ملاحظات إضافية حول المصروف.',
                    'project_id' => $project?->id,
                    'department_id' => $department?->id,
                    'account_id' => $account?->id,
                    'fiscal_period_id' => $currentPeriod?->id,
                    'approved_at' => $approvedAt,
                    'approved_by' => $approvedBy,
                    'paid_at' => $paidAt,
                    'paid_by' => $paidBy,
                    'payment_method' => $status === 'paid' || $status === 'approved' ? 'cash' : null,
                ]
            );

            $expenses[] = $expense;
        }

        $this->command->info('   ✅ Created '.count($expenses).' expenses');
    }

    private function createInvoices($user, $clients)
    {
        $invoices = [];
        $statuses = ['draft', 'sent', 'paid', 'overdue', 'partially_paid'];
        $currentPeriod = FiscalPeriod::getCurrentPeriod();

        $itemSets = [
            [
                ['description' => 'مراجعة سنوية للقوائم المالية', 'quantity' => 1, 'rate' => 25000],
                ['description' => 'إعداد تقرير المراجع', 'quantity' => 1, 'rate' => 15000],
                ['description' => 'استشارة محاسبية', 'quantity' => 1, 'rate' => 10000],
            ],
            [
                ['description' => 'إعداد إقرار ضريبي (شركات)', 'quantity' => 1, 'rate' => 20000],
                ['description' => 'إعداد إقرار ضريبي (أفراد)', 'quantity' => 1, 'rate' => 8000],
                ['description' => 'مراجعة ضريبية مبدئية', 'quantity' => 1, 'rate' => 12000],
            ],
            [
                ['description' => 'إعداد قوائم مالية سنوية', 'quantity' => 1, 'rate' => 18000],
                ['description' => 'تدقيق داخلي', 'quantity' => 1, 'rate' => 22000],
            ],
            [
                ['description' => 'تحليل وتخطيط ضريبي', 'quantity' => 1, 'rate' => 15000],
                ['description' => 'باقة خدمات محاسبية كاملة', 'quantity' => 1, 'rate' => 45000],
                ['description' => 'كشوف رواتب ومساهمات', 'quantity' => 1, 'rate' => 6000],
            ],
        ];

        $clientsToUse = $clients->isNotEmpty() ? $clients->take(20) : collect();

        if ($clientsToUse->isEmpty()) {
            // Create invoices without clients
            for ($i = 0; $i < 15; $i++) {
                $itemSet = $itemSets[array_rand($itemSets)];
                $status = $statuses[array_rand($statuses)];

                $items = [];
                $subtotal = 0;
                foreach ($itemSet as $item) {
                    $amount = $item['quantity'] * $item['rate'];
                    $items[] = array_merge($item, ['amount' => $amount]);
                    $subtotal += $amount;
                }

                $taxRate = 15;
                $taxAmount = ($subtotal * $taxRate) / 100;
                $total = $subtotal + $taxAmount;

                $invoiceDate = now()->subDays(rand(1, 90));
                $dueDate = $invoiceDate->copy()->addDays(rand(15, 45));
                $invoiceNumber = 'INV-'.now()->format('Y').'-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT);

                $invoiceData = [
                    'created_by' => $user->id,
                    'client_name' => 'مكلف / عميل '.($i + 1),
                    'client_email' => 'client'.($i + 1).'@mohaseba-demo.com',
                    'client_phone' => '+20 1'.rand(0, 2).rand(100000000, 999999999),
                    'client_address' => 'القاهرة، مصر',
                    'items' => $items,
                    'subtotal' => $subtotal,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'currency' => 'EGP',
                    'status' => $status,
                    'invoice_date' => $invoiceDate,
                    'due_date' => $dueDate,
                    'description' => 'فاتورة أتعاب خدمات محاسبية / مراجعة',
                    'fiscal_period_id' => $currentPeriod?->id,
                ];

                if ($status === 'sent') {
                    $invoiceData['sent_at'] = $invoiceDate->copy()->addDays(rand(1, 5));
                } elseif ($status === 'paid') {
                    $invoiceData['paid_date'] = $dueDate->copy()->subDays(rand(0, 10));
                    $invoiceData['sent_at'] = $invoiceDate->copy()->addDays(rand(1, 5));
                } elseif ($status === 'overdue') {
                    $invoiceData['due_date'] = now()->subDays(rand(5, 30));
                    $invoiceData['sent_at'] = $invoiceDate->copy()->addDays(rand(1, 5));
                }

                $invoices[] = Invoice::updateOrCreate(
                    ['invoice_number' => $invoiceNumber],
                    $invoiceData
                );
            }
        } else {
            foreach ($clientsToUse as $index => $client) {
                $itemSet = $itemSets[$index % count($itemSets)];
                $status = $statuses[$index % count($statuses)];

                $items = [];
                $subtotal = 0;
                foreach ($itemSet as $item) {
                    $amount = $item['quantity'] * $item['rate'];
                    $items[] = array_merge($item, ['amount' => $amount]);
                    $subtotal += $amount;
                }

                $taxRate = 15;
                $taxAmount = ($subtotal * $taxRate) / 100;
                $total = $subtotal + $taxAmount;

                $invoiceDate = now()->subDays(rand(1, 90));
                $dueDate = $invoiceDate->copy()->addDays(rand(15, 45));
                $invoiceNumber = 'INV-'.now()->format('Y').'-'.str_pad($index + 100, 4, '0', STR_PAD_LEFT);

                $invoiceData = [
                    'created_by' => $user->id,
                    'client_id' => $client->id,
                    'client_name' => $client->name,
                    'client_email' => $client->email,
                    'client_phone' => $client->phone,
                    'client_address' => $client->address,
                    'items' => $items,
                    'subtotal' => $subtotal,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'currency' => 'EGP',
                    'status' => $status,
                    'invoice_date' => $invoiceDate,
                    'due_date' => $dueDate,
                    'description' => 'فاتورة أتعاب خدمات محاسبية / مراجعة',
                    'fiscal_period_id' => $currentPeriod?->id,
                ];

                if ($status === 'sent') {
                    $invoiceData['sent_at'] = $invoiceDate->copy()->addDays(rand(1, 5));
                } elseif ($status === 'paid') {
                    $invoiceData['paid_date'] = $dueDate->copy()->subDays(rand(0, 10));
                    $invoiceData['sent_at'] = $invoiceDate->copy()->addDays(rand(1, 5));
                } elseif ($status === 'overdue') {
                    $invoiceData['due_date'] = now()->subDays(rand(5, 30));
                    $invoiceData['sent_at'] = $invoiceDate->copy()->addDays(rand(1, 5));
                }

                $invoices[] = Invoice::updateOrCreate(
                    ['invoice_number' => $invoiceNumber],
                    $invoiceData
                );
            }
        }

        $this->command->info('   ✅ Created '.count($invoices).' invoices');

        return collect($invoices);
    }

    private function createPayments($user, $invoices, $clients, $bankAccounts)
    {
        $paymentMethods = ['cash', 'bank_transfer', 'credit_card', 'cheque', 'online'];
        $statuses = ['pending', 'processing', 'completed', 'failed'];
        $payments = [];

        // Create payments for paid invoices
        $paidInvoices = $invoices->where('status', 'paid')->take(10);

        foreach ($paidInvoices as $index => $invoice) {
            $referenceNumber = 'PAY-'.now()->format('Y').'-'.str_pad($index + 1, 4, '0', STR_PAD_LEFT);
            $payment = Payment::updateOrCreate(
                ['reference_number' => $referenceNumber],
                [
                    'created_by' => $user->id,
                    'invoice_id' => $invoice->id,
                    'client_id' => $invoice->client_id,
                    'client_name' => $invoice->client_name,
                    'amount' => $invoice->total,
                    'currency' => $invoice->currency,
                    'payment_method' => $paymentMethods[array_rand($paymentMethods)],
                    'payment_date' => $invoice->paid_date ?? $invoice->invoice_date->copy()->addDays(rand(1, 30)),
                    'status' => 'completed',
                    'notes' => 'دفعة للفاتورة رقم '.$invoice->invoice_number,
                ]
            );
            $payments[] = $payment;
        }

        // Create additional standalone payments
        $standaloneClients = $clients->isNotEmpty() ? $clients->take(5) : collect();

        foreach ($standaloneClients as $client) {
            $referenceNumber = 'PAY-'.now()->format('Y').'-'.str_pad(rand(2000, 2999), 4, '0', STR_PAD_LEFT);
            $payment = Payment::updateOrCreate(
                ['reference_number' => $referenceNumber],
                [
                    'created_by' => $user->id,
                    'client_id' => $client->id,
                    'client_name' => $client->name,
                    'amount' => rand(5000, 50000),
                    'currency' => 'EGP',
                    'payment_method' => $paymentMethods[array_rand($paymentMethods)],
                    'payment_date' => now()->subDays(rand(1, 60)),
                    'status' => $statuses[array_rand($statuses)],
                    'notes' => 'دفعة مستقلة من العميل',
                ]
            );
            $payments[] = $payment;
        }

        $this->command->info('   ✅ Created '.count($payments).' payments');
    }

    private function createJournalEntries($user, $accounts)
    {
        if (! $accounts['cash'] || ! $accounts['sales'] || ! $accounts['expense']) {
            $this->command->warn('   ⚠️  Required accounts not found. Skipping journal entries.');

            return;
        }

        $entries = [
            [
                'entry_date' => now()->subDays(30),
                'description' => 'مبيعات نقدية',
                'narration' => 'بيع بضائع نقداً',
                'lines' => [
                    ['account_id' => $accounts['cash']->id, 'description' => 'استلام نقدية', 'debit_amount' => 50000, 'credit_amount' => 0],
                    ['account_id' => $accounts['sales']->id, 'description' => 'إيراد مبيعات', 'debit_amount' => 0, 'credit_amount' => 50000],
                ],
            ],
            [
                'entry_date' => now()->subDays(25),
                'description' => 'دفع رواتب',
                'narration' => 'دفع رواتب الموظفين',
                'lines' => [
                    ['account_id' => $accounts['expense']->id, 'description' => 'رواتب الموظفين', 'debit_amount' => 30000, 'credit_amount' => 0],
                    ['account_id' => $accounts['cash']->id, 'description' => 'دفع نقدي', 'debit_amount' => 0, 'credit_amount' => 30000],
                ],
            ],
            [
                'entry_date' => now()->subDays(20),
                'description' => 'مبيعات إضافية',
                'narration' => 'مبيعات إضافية من العملاء',
                'lines' => [
                    ['account_id' => $accounts['cash']->id, 'description' => 'استلام نقدية', 'debit_amount' => 75000, 'credit_amount' => 0],
                    ['account_id' => $accounts['sales']->id, 'description' => 'إيراد مبيعات', 'debit_amount' => 0, 'credit_amount' => 75000],
                ],
            ],
            [
                'entry_date' => now()->subDays(15),
                'description' => 'مصروفات تشغيلية',
                'narration' => 'مصروفات تشغيلية متنوعة',
                'lines' => [
                    ['account_id' => $accounts['expense']->id, 'description' => 'مصروفات تشغيلية', 'debit_amount' => 15000, 'credit_amount' => 0],
                    ['account_id' => $accounts['cash']->id, 'description' => 'دفع نقدي', 'debit_amount' => 0, 'credit_amount' => 15000],
                ],
            ],
            [
                'entry_date' => now()->subDays(10),
                'description' => 'مبيعات شهرية',
                'narration' => 'إجمالي المبيعات الشهرية',
                'lines' => [
                    ['account_id' => $accounts['cash']->id, 'description' => 'استلام نقدية', 'debit_amount' => 100000, 'credit_amount' => 0],
                    ['account_id' => $accounts['sales']->id, 'description' => 'إيراد مبيعات', 'debit_amount' => 0, 'credit_amount' => 100000],
                ],
            ],
        ];

        foreach ($entries as $index => $entryData) {
            $totalDebit = collect($entryData['lines'])->sum('debit_amount');
            $totalCredit = collect($entryData['lines'])->sum('credit_amount');

            $entry = JournalEntry::updateOrCreate(
                [
                    'entry_date' => $entryData['entry_date'],
                    'description' => $entryData['description'],
                ],
                [
                    'narration' => $entryData['narration'],
                    'entry_number' => 'JE-'.now()->format('Y').'-'.str_pad($index + 1, 6, '0', STR_PAD_LEFT),
                    'total_debit' => $totalDebit,
                    'total_credit' => $totalCredit,
                    'created_by' => $user->id,
                    'status' => 'posted',
                    'posted_by' => $user->id,
                    'posted_at' => $entryData['entry_date'],
                ]
            );

            // Only create lines if entry was just created
            if ($entry->wasRecentlyCreated) {
                foreach ($entryData['lines'] as $lineIndex => $lineData) {
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'account_id' => $lineData['account_id'],
                        'description' => $lineData['description'],
                        'debit_amount' => $lineData['debit_amount'],
                        'credit_amount' => $lineData['credit_amount'],
                        'line_order' => $lineIndex + 1,
                    ]);
                }
            }
        }

        $this->command->info('   ✅ Created '.count($entries).' journal entries');
    }

    private function createPettyCash($user)
    {
        $categories = ['مكتبية', 'سفر', 'قرطاسية', 'صيانة', 'مراجعة'];
        $statuses = ['pending', 'approved', 'reimbursed'];
        $employeeNames = ['أحمد محمد', 'فاطمة علي', 'خالد سعيد', 'سارة أحمد', 'محمد حسن'];

        for ($i = 0; $i < 20; $i++) {
            $status = $statuses[array_rand($statuses)];
            $expenseDate = now()->subDays(rand(1, 60));
            $approvedAt = null;
            $reimbursedAt = null;
            $approvedBy = null;
            $reimbursedBy = null;

            if (in_array($status, ['approved', 'reimbursed'])) {
                $approvedAt = $expenseDate->copy()->addDays(rand(1, 5));
                $approvedBy = $user->id;
            }

            if ($status === 'reimbursed') {
                $reimbursedAt = $approvedAt->copy()->addDays(rand(1, 10));
                $reimbursedBy = $user->id;
            }

            $receiptNumber = 'PC-'.now()->format('Y').'-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT);
            PettyCash::updateOrCreate(
                ['expense_number' => $receiptNumber],
                [
                    'created_by' => $user->id,
                    'expense_date' => $expenseDate,
                    'description' => 'مصروفات صغيرة - '.$categories[array_rand($categories)],
                    'amount' => rand(50, 2000),
                    'currency' => 'EGP',
                    'employee_name' => $employeeNames[array_rand($employeeNames)],
                    'category' => $categories[array_rand($categories)],
                    'receipt_notes' => 'ملاحظات على الإيصال',
                    'status' => $status,
                    'approved_at' => $approvedAt,
                    'approved_by' => $approvedBy,
                    'reimbursed_at' => $reimbursedAt,
                    'reimbursed_by' => $reimbursedBy,
                ]);
        }

        $this->command->info('   ✅ Created 20 petty cash entries');
    }

    private function createReconciliations($user, $bankAccounts, $accounts)
    {
        if ($bankAccounts->isEmpty()) {
            $this->command->warn('   ⚠️  No bank accounts found. Skipping reconciliations.');

            return;
        }

        // Get a cash or bank account from chart of accounts
        $bankAccount = $accounts['cash'] ?? $accounts['bank'] ?? ChartOfAccount::where('account_type', 'Asset')->first();

        if (! $bankAccount) {
            $this->command->warn('   ⚠️  No suitable account found for reconciliations. Skipping.');

            return;
        }

        foreach ($bankAccounts->take(2) as $index => $bankAccountEntity) {
            $systemBalance = $bankAccountEntity->balance ? (float) $bankAccountEntity->balance : rand(100000, 500000);
            $actualBalance = $systemBalance + rand(-5000, 5000);
            $difference = $actualBalance - $systemBalance;
            $reconciliationDate = now()->subDays(rand(1, 30));

            Reconciliation::updateOrCreate(
                [
                    'entity_type' => 'App\Models\BankAccount',
                    'entity_id' => $bankAccountEntity->id,
                    'reconciliation_date' => $reconciliationDate,
                ],
                [
                    'reconciliation_type' => 'Bank',
                    'account_id' => $bankAccount->id,
                    'system_balance' => $systemBalance,
                    'actual_balance' => $actualBalance,
                    'difference' => $difference,
                    'status' => $difference == 0 ? 'Reconciled' : (abs($difference) < 100 ? 'Reconciled' : 'Adjustments Needed'),
                    'reconciled_by' => $user->id,
                    'reconciled_at' => $reconciliationDate,
                    'notes' => 'تسوية بنكية روتينية',
                ]
            );
        }

        $this->command->info('   ✅ Created '.min(2, $bankAccounts->count()).' reconciliations');
    }
}
