<?php

namespace Tests\Unit\Models;

use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustodyTest extends TestCase
{
    protected User $employee;

    protected User $creator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->employee = User::factory()->create(['status' => 'active']);
        $this->creator = User::factory()->create(['status' => 'active']);
        // تسليم العهدة يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->startOfYear()->subMonth(), 'end_date' => now()->endOfYear()->addYear(),
            'fiscal_year' => now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);
    }

    #[Test]
    public function custody_belongs_to_employee_and_has_given_at_renewed_at(): void
    {
        $givenAt = now()->subDays(5)->setTime(10, 30, 0);
        $renewedAt = now()->subDays(2)->setTime(14, 0, 0);

        $custody = Custody::create([
            'code' => 'CUST-'.now()->year.'-0001',
            'amount' => 20000,
            'employee_id' => $this->employee->id,
            'branch_id' => null,
            'project_id' => null,
            'client_id' => null,
            'purpose' => 'عهدة تشغيلية',
            'status' => 'approved',
            'created_by' => $this->creator->id,
            'given_at' => $givenAt,
            'renewed_at' => $renewedAt,
        ]);

        $this->assertNotNull($custody->id);
        $this->assertEquals($this->employee->id, $custody->employee_id);
        $this->assertNull($custody->project_id);
        $this->assertNull($custody->client_id);
        $this->assertNotNull($custody->given_at);
        $this->assertEquals($givenAt->format('Y-m-d H:i'), $custody->given_at->format('Y-m-d H:i'));
        $this->assertNotNull($custody->renewed_at);
        $this->assertEquals($renewedAt->format('Y-m-d H:i'), $custody->renewed_at->format('Y-m-d H:i'));
        $this->assertTrue($custody->relationLoaded('employee') === false);
        $custody->load('employee');
        $this->assertEquals($this->employee->id, $custody->employee->id);
    }

    #[Test]
    public function update_total_expenses_sums_expenses_and_updates_remaining(): void
    {
        $custody = Custody::create([
            'code' => 'CUST-'.now()->year.'-0002',
            'amount' => 10000,
            'employee_id' => $this->employee->id,
            'status' => 'approved',
            'created_by' => $this->creator->id,
            'given_at' => now(),
        ]);

        CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'fees',
            'expense_category' => 'fees',
            'amount' => 1500,
            'description' => 'رسوم',
            'expense_date' => now(),
            'created_by' => $this->employee->id,
        ]);
        CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'expenses',
            'expense_category' => 'transportation',
            'amount' => 500,
            'description' => 'مواصلات',
            'expense_date' => now(),
            'created_by' => $this->employee->id,
        ]);

        $custody->updateTotalExpenses();

        $custody->refresh();
        $this->assertEquals(2000, (float) $custody->total_expenses);
        $this->assertEquals(8000, (float) $custody->remaining_amount);
    }

    #[Test]
    public function expense_category_labels_are_correct(): void
    {
        $custody = Custody::create([
            'code' => 'CUST-'.now()->year.'-0003',
            'amount' => 5000,
            'employee_id' => $this->employee->id,
            'status' => 'approved',
            'created_by' => $this->creator->id,
            'given_at' => now(),
        ]);

        $fees = CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'fees',
            'expense_category' => 'fees',
            'amount' => 100,
            'description' => 'رسوم',
            'expense_date' => now(),
            'created_by' => $this->employee->id,
        ]);
        $transport = CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'expenses',
            'expense_category' => 'transportation',
            'amount' => 100,
            'description' => 'مواصلات',
            'expense_date' => now(),
            'created_by' => $this->employee->id,
        ]);
        $other = CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'expenses',
            'expense_category' => 'other',
            'amount' => 100,
            'description' => 'أخرى',
            'expense_date' => now(),
            'created_by' => $this->employee->id,
        ]);

        $this->assertEquals('رسوم', $fees->expense_category_label);
        $this->assertEquals('مواصلات', $transport->expense_category_label);
        $this->assertEquals('أخرى', $other->expense_category_label);
    }

    #[Test]
    public function can_add_expenses_only_when_approved(): void
    {
        $custodyApproved = Custody::create([
            'code' => 'CUST-'.now()->year.'-0004',
            'amount' => 5000,
            'employee_id' => $this->employee->id,
            'status' => 'approved',
            'created_by' => $this->creator->id,
            'given_at' => now(),
        ]);
        $custodyPending = Custody::create([
            'code' => 'CUST-'.now()->year.'-0005',
            'amount' => 5000,
            'employee_id' => $this->employee->id,
            'status' => 'pending_accountant_approval',
            'created_by' => $this->creator->id,
            'given_at' => now(),
        ]);

        $this->assertTrue($custodyApproved->canAddExpenses());
        $this->assertFalse($custodyPending->canAddExpenses());
    }

    #[Test]
    public function auto_code_increments_after_soft_delete_without_reusing_number(): void
    {
        $year = (int) now()->year;
        $first = Custody::create([
            'code' => 'CUST-'.$year.'-0001',
            'amount' => 100,
            'employee_id' => $this->employee->id,
            'status' => 'approved',
            'created_by' => $this->creator->id,
            'given_at' => now(),
            'tenant_id' => 1,
        ]);
        $first->delete();

        $second = Custody::create([
            'amount' => 200,
            'employee_id' => $this->employee->id,
            'status' => 'approved',
            'created_by' => $this->creator->id,
            'given_at' => now(),
            'tenant_id' => 1,
        ]);

        $this->assertSame('CUST-'.$year.'-0002', $second->code);
    }
}
