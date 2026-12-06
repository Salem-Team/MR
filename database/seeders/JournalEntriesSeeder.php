<?php

namespace Database\Seeders;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use App\Models\User;
use Illuminate\Database\Seeder;

class JournalEntriesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get the first user as creator
        $user = User::first();
        if (! $user) {
            $this->command->error('No users found. Please create a user first.');

            return;
        }

        // Get accounts for journal entries
        $cashAccount = ChartOfAccount::where('account_code', '1110')->first();
        $salesAccount = ChartOfAccount::where('account_code', '4100')->first();
        $expenseAccount = ChartOfAccount::where('account_code', '5210')->first();
        $suppliersAccount = ChartOfAccount::where('account_code', '2110')->first();
        $inventoryAccount = ChartOfAccount::where('account_code', '1130')->first();
        $cogsAccount = ChartOfAccount::where('account_code', '5100')->first();

        // Use any available account if specific ones don't exist
        if (! $cashAccount) {
            $cashAccount = ChartOfAccount::where('account_type', 'assets')->first();
        }
        if (! $salesAccount) {
            $salesAccount = ChartOfAccount::where('account_type', 'revenue')->first();
        }
        if (! $expenseAccount) {
            $expenseAccount = ChartOfAccount::where('account_type', 'expenses')->first();
        }
        if (! $suppliersAccount) {
            $suppliersAccount = ChartOfAccount::where('account_type', 'liabilities')->first();
        }
        if (! $inventoryAccount) {
            $inventoryAccount = ChartOfAccount::where('account_type', 'assets')->first();
        }
        if (! $cogsAccount) {
            $cogsAccount = ChartOfAccount::where('account_type', 'expenses')->first();
        }

        if (! $cashAccount || ! $salesAccount || ! $expenseAccount || ! $suppliersAccount) {
            $this->command->warn('Some required accounts not found. Skipping journal entries seeding.');

            return;
        }

        // Do NOT truncate - FinanceDemoSeeder may have already created entries. We add supplementary entries by unique entry_number (1000+ range).

        // Sample Journal Entries (supplementary to FinanceDemoSeeder)
        $journalEntries = [
            // Entry 1: Cash Sale
            [
                'entry_date' => now()->subDays(10),
                'description' => 'مبيعات نقدية',
                'narration' => 'بيع بضائع نقداً للعميل أحمد محمد',
                'lines' => [
                    [
                        'account_id' => $cashAccount->id,
                        'description' => 'استلام نقدية من مبيعات',
                        'debit_amount' => 5000,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_id' => $salesAccount->id,
                        'description' => 'إيراد مبيعات',
                        'debit_amount' => 0,
                        'credit_amount' => 5000,
                    ],
                ],
            ],

            // Entry 2: Salary Payment
            [
                'entry_date' => now()->subDays(8),
                'description' => 'دفع رواتب الموظفين',
                'narration' => 'دفع رواتب شهر ديسمبر 2024',
                'lines' => [
                    [
                        'account_id' => $expenseAccount->id,
                        'description' => 'رواتب الموظفين',
                        'debit_amount' => 15000,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_id' => $cashAccount->id,
                        'description' => 'دفع نقدي للرواتب',
                        'debit_amount' => 0,
                        'credit_amount' => 15000,
                    ],
                ],
            ],

            // Entry 3: Purchase on Credit
            [
                'entry_date' => now()->subDays(5),
                'description' => 'شراء بضائع بالآجل',
                'narration' => 'شراء مواد خام من شركة النور التجارية',
                'lines' => [
                    [
                        'account_id' => $inventoryAccount->id,
                        'description' => 'شراء مواد خام',
                        'debit_amount' => 8000,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_id' => $suppliersAccount->id,
                        'description' => 'مستحق للموردين',
                        'debit_amount' => 0,
                        'credit_amount' => 8000,
                    ],
                ],
            ],

            // Entry 4: Cost of Goods Sold
            [
                'entry_date' => now()->subDays(3),
                'description' => 'تكلفة البضاعة المباعة',
                'narration' => 'تسجيل تكلفة البضائع المباعة',
                'lines' => [
                    [
                        'account_id' => $cogsAccount ? $cogsAccount->id : $expenseAccount->id,
                        'description' => 'تكلفة البضاعة المباعة',
                        'debit_amount' => 3000,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_id' => $inventoryAccount->id,
                        'description' => 'تخفيض المخزون',
                        'debit_amount' => 0,
                        'credit_amount' => 3000,
                    ],
                ],
            ],

            // Entry 5: Payment to Supplier
            [
                'entry_date' => now()->subDays(1),
                'description' => 'دفع للموردين',
                'narration' => 'دفع جزء من المستحق لشركة النور التجارية',
                'lines' => [
                    [
                        'account_id' => $suppliersAccount->id,
                        'description' => 'تسديد للموردين',
                        'debit_amount' => 5000,
                        'credit_amount' => 0,
                    ],
                    [
                        'account_id' => $cashAccount->id,
                        'description' => 'دفع نقدي',
                        'debit_amount' => 0,
                        'credit_amount' => 5000,
                    ],
                ],
            ],
        ];

        foreach ($journalEntries as $index => $entryData) {
            $entryNumber = 'JE-'.now()->format('Y').'-'.str_pad((string) ($index + 1000), 6, '0', STR_PAD_LEFT);
            $existing = JournalEntry::where('entry_number', $entryNumber)->first();
            if ($existing) {
                continue;
            }

            $totalDebit = collect($entryData['lines'])->sum('debit_amount');
            $totalCredit = collect($entryData['lines'])->sum('credit_amount');

            $entry = JournalEntry::create([
                'entry_number' => $entryNumber,
                'entry_date' => $entryData['entry_date'],
                'description' => $entryData['description'],
                'narration' => $entryData['narration'],
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'created_by' => $user->id,
                'status' => 'posted',
                'posted_by' => $user->id,
                'posted_at' => $entryData['entry_date'],
            ]);

            foreach ($entryData['lines'] as $lineIndex => $lineData) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $lineData['account_id'],
                    'description' => $lineData['description'],
                    'debit_amount' => $lineData['debit_amount'],
                    'credit_amount' => $lineData['credit_amount'],
                    'line_order' => $lineIndex + 1,
                ]);

                $account = ChartOfAccount::find($lineData['account_id']);
                if ($account && method_exists($account, 'updateBalance')) {
                    $account->updateBalance($lineData['debit_amount'], $lineData['credit_amount']);
                }
            }
        }

        $this->command->info('Journal Entries seeded successfully with '.count($journalEntries).' entries.');
    }
}
