<?php

namespace Tests\Feature\Finance;

use App\Models\Client;
use App\Models\ClientBoq;
use App\Models\Finance\Expense;
use App\Models\Project;
use PHPUnit\Framework\Attributes\Test;

class ExpenseBoqCategoryTest extends FinanceAuditTestCase
{
    #[Test]
    public function an_expense_takes_a_boq_item_of_its_own_project_as_its_type(): void
    {
        $client = Client::create(['name' => 'عميل', 'email' => uniqid().'@example.com', 'status' => 'active']);
        $boq = ClientBoq::create(['tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'number' => 'BOQ-1', 'issued_at' => '2026-12-01', 'status' => 'issued', 'admin_pct' => 0, 'vat_pct' => 0, 'discount' => 0]);
        $boq->items()->create(['group_no' => 1, 'group_name' => 'هدم', 'code' => '1.1', 'description' => 'هدم حوائط', 'unit' => 'م2', 'qty' => 1, 'unit_price' => 1, 'sort' => 0]);
        $project = Project::create(['name' => 'مشروع', 'code' => 'BOQ-T1', 'start_date' => '2026-01-01', 'client_id' => $client->id, 'tenant_id' => $client->tenant_id]);
        $label = 'مقايسة: 1.1 هدم حوائط';
        $this->assertSame([$label], $project->boqCategories());

        $payload = [
            'category' => $label, 'description' => 'عمالة هدم', 'amount' => 50, 'currency' => 'EGP',
            'expense_date' => '2026-03-01', 'status' => 'draft', 'project_id' => $project->id,
        ];
        $this->post(route('finance.expenses.store'), ['category' => 'مقايسة: بند آخر'] + $payload)->assertSessionHasErrors('category');
        $this->post(route('finance.expenses.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($label, Expense::latest('id')->value('category'));
        $this->get(route('finance.expenses.create'))->assertOk();
    }
}
