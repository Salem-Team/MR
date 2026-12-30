<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\JournalEntry;
use PHPUnit\Framework\Attributes\Test;

class JournalEntryTaxTest extends FinanceAuditTestCase
{
    #[Test]
    public function line_tax_is_posted_to_the_tax_account_and_the_entry_stays_balanced(): void
    {
        $this->period(\Carbon\Carbon::parse('2026-03-01'), 'Open');
        $expense = ChartOfAccount::create(['account_code' => '9201', 'account_name' => 'مصروف', 'account_type' => 'expenses', 'is_active' => true]);
        $cash = ChartOfAccount::create(['account_code' => '9202', 'account_name' => 'نقدية', 'account_type' => 'assets', 'is_active' => true]);
        $payload = fn (float $paid) => [
            'entry_date' => '2026-03-01',
            'description' => 'مشتريات',
            'lines' => [
                ['account_id' => $expense->id, 'debit_amount' => 100, 'credit_amount' => 0, 'tax_rate' => 14, 'description' => 'خامات', 'notes' => ''],
                ['account_id' => $cash->id, 'debit_amount' => 0, 'credit_amount' => $paid, 'description' => 'سداد', 'notes' => ''],
            ],
        ];

        ChartOfAccount::where('account_name', 'like', '%ضريب%')->update(['is_active' => false]);
        $this->post(route('finance.journal-entries.store'), $payload(114))->assertSessionHasNoErrors(); // بلا حساب مسمّى: حساب ضريبة الفواتير

        $vat = ChartOfAccount::create(['account_code' => '9203', 'account_name' => 'ضريبة القيمة المضافة - مدخلات', 'account_type' => 'assets', 'is_active' => true]);
        $this->post(route('finance.journal-entries.store'), $payload(100))->assertSessionHasErrors('lines');
        $this->post(route('finance.journal-entries.store'), $payload(114))->assertSessionHasNoErrors();

        $entry = JournalEntry::latest('id')->first();
        $this->assertSame('114.00', (string) $entry->total_debit);
        $this->assertSame('14.00', (string) $entry->lines()->where('account_id', $vat->id)->value('debit_amount'));

        // التعديل يعيد توليد سطر الضريبة ولا يكرره
        $this->put(route('finance.journal-entries.update', $entry), $payload(114))->assertSessionHasNoErrors();
        $this->assertSame(1, $entry->lines()->where('is_tax_line', true)->count());
        $this->assertSame(3, $entry->lines()->count());
    }
}
