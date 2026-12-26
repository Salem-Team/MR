<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\Custody;
use App\Models\CustodyExpense;
use App\Models\User;
use Database\Seeders\CustodiesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات وحدة العهد: القائمة، الإنشاء (عهدة بالموظف فقط)، العرض، ملف العهدة للموظفين، والسيدر.
 */
class CustodyWorkflowTest extends TestCase
{
    protected User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');
        // حفظ العهدة المعتمدة يتطلب فترة محاسبية مفتوحة
        \App\Models\Finance\FiscalPeriod::create([
            'period_name' => 'FY', 'start_date' => now()->subYear(), 'end_date' => now()->addYear(),
            'fiscal_year' => (int) now()->year, 'period_number' => 1, 'status' => 'Open',
        ]);

        $this->superadmin = User::where('email', 'superadmin@admin.com')->first();
        $this->assertNotNull($this->superadmin, 'Superadmin must exist');
    }

    protected function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'test',
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    private function assertOkOrRedirectOrConflict(int $status): void
    {
        $this->assertContains($status, [200, 302, 409], "Expected 200/302/409, got {$status}");
    }

    #[Test]
    public function custodies_index_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $r = $this->get(route('custodies.index'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());
    }

    #[Test]
    public function custodies_create_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $r = $this->get(route('custodies.create'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());
    }

    #[Test]
    public function custodies_store_employee_only_redirects_to_show(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $this->assertNotNull($employee);

        $givenAt = now()->subDays(2)->format('Y-m-d\TH:i');
        $payload = [
            'amount' => 15000,
            'employee_id' => $employee->id,
            'branch_id' => '',
            'purpose' => 'عهدة تشغيلية - رسوم ومواصلات',
            'notes' => '',
            'deduct_from_project' => false,
            'given_at' => $givenAt, 'payment_method' => 'cash',
            'projects' => [],
        ];

        $response = $this->post(route('custodies.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();
        $this->assertStringContainsString('/custodies/', $response->headers->get('Location'));

        $custody = Custody::latest('id')->first();
        $this->assertNotNull($custody);
        $this->assertEquals($employee->id, $custody->employee_id);
        $this->assertNotNull($custody->given_at);
        $this->assertEquals(15000, (float) $custody->amount);
        $this->assertSame(Custody::STATUS_APPROVED, $custody->status);
        $this->assertSame($this->superadmin->id, $custody->accountant_approved_by);
        $this->assertSame($this->superadmin->id, $custody->admin_approved_by);
    }

    #[Test]
    public function custodies_store_ignores_deduct_from_project_payload_and_creates_employee_only(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $this->assertNotNull($employee);

        $payload = [
            'amount' => 1000,
            'employee_id' => $employee->id,
            'branch_id' => '',
            'purpose' => 'test',
            'notes' => '',
            'deduct_from_project' => true,
            'given_at' => '', 'payment_method' => 'cash',
            'projects' => [],
        ];

        $response = $this->post(route('custodies.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();

        $custody = Custody::latest('id')->first();
        $this->assertNotNull($custody);
        $this->assertFalse((bool) $custody->deduct_from_project);
        $this->assertEquals(1000, (float) $custody->amount);
    }

    #[Test]
    public function custodies_store_empty_string_client_id_still_creates_standalone_custody(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $this->assertNotNull($employee);

        $payload = [
            'amount' => 500,
            'employee_id' => $employee->id,
            'branch_id' => '',
            'client_id' => '',
            'purpose' => 'عهدة يومية',
            'notes' => '',
            'deduct_from_project' => false,
            'given_at' => '', 'payment_method' => 'cash',
            'projects' => [],
        ];

        $response = $this->post(route('custodies.store'), $payload, $this->inertiaHeaders());
        $response->assertRedirect();

        $custody = Custody::latest('id')->first();
        $this->assertNotNull($custody);
        $this->assertNull($custody->client_id);
        $this->assertEquals(500, (float) $custody->amount);
    }

    #[Test]
    public function custodies_show_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $custody = Custody::create([
            'code' => 'CUST-'.now()->year.'-0001',
            'amount' => 20000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now()->subDays(5),
            'renewed_at' => now()->subDays(1),
        ]);

        $r = $this->get(route('custodies.show', $custody), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());
    }

    #[Test]
    public function custodies_reports_employee_file_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        Custody::create([
            'code' => 'CUST-'.now()->year.'-0001',
            'amount' => 10000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);

        $r = $this->get(route('custodies.reports.employee-file'), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());
    }

    #[Test]
    public function custodies_reports_employee_file_show_returns_ok(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        Custody::create([
            'code' => 'CUST-'.now()->year.'-0001',
            'amount' => 10000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);

        $r = $this->get(route('custodies.reports.employee-file.show', $employee), $this->inertiaHeaders());
        $this->assertOkOrRedirectOrConflict($r->status());
    }

    #[Test]
    public function custodies_seeder_creates_employee_only_data_with_given_at_and_expense_categories(): void
    {
        Branch::create([
            'name' => 'فرع تجريبي',
            'code' => 'BR-TEST',
            'is_active' => true,
        ]);

        $seeder = new CustodiesSeeder;
        $seeder->run();

        $custodies = Custody::all();
        $this->assertGreaterThan(0, $custodies->count(), 'Seeder should create at least one custody');

        foreach ($custodies as $custody) {
            $this->assertNotNull($custody->employee_id, 'Custody must have employee_id');
            $this->assertNotNull($custody->given_at, 'Custody must have given_at');
            $this->assertNotEmpty($custody->code, 'Custody must have code');
        }

        $withExpenses = Custody::has('expenses')->get();
        if ($withExpenses->isNotEmpty()) {
            $expense = $withExpenses->first()->expenses->first();
            $this->assertContains($expense->expense_category, ['fees', 'transportation', 'other'], 'Expense must have valid expense_category');
        }
    }

    #[Test]
    public function add_expense_requires_expense_category(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $custody = Custody::create([
            'code' => 'CUST-'.now()->year.'-9999',
            'amount' => 20000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);

        $payload = [
            'type' => 'expenses',
            'expense_category' => 'transportation',
            'amount' => 300,
            'description' => 'مواصلات أوبر',
            'expense_date' => now()->format('Y-m-d'), 'payment_method' => 'cash',
        ];

        $response = $this->post(route('custodies.add-expense', $custody), $payload, $this->inertiaHeaders());
        $response->assertRedirect();

        $expense = CustodyExpense::where('custody_id', $custody->id)->first();
        $this->assertNotNull($expense);
        $this->assertEquals('transportation', $expense->expense_category);
        $this->assertEquals(300, (float) $expense->amount);
    }

    #[Test]
    public function custodies_show_nonexistent_returns_404(): void
    {
        $this->actingAs($this->superadmin, 'web');
        $response = $this->get(route('custodies.show', ['custody' => 999999]), $this->inertiaHeaders());
        $response->assertStatus(404);
    }

    #[Test]
    public function custodies_show_with_expenses_no_documents_returns_200(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $custody = Custody::create([
            'code' => 'CUST-SHOW-'.now()->year,
            'amount' => 25000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);
        CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'expenses',
            'expense_category' => 'other',
            'amount' => 100,
            'description' => 'مصروف بلا مستندات',
            'expense_date' => now(),
            'documents' => null,
            'created_by' => $this->superadmin->id,
        ]);

        $response = $this->get(route('custodies.show', $custody), $this->inertiaHeaders());
        $response->assertOk();
    }

    #[Test]
    public function custodies_show_inertia_payload_uses_custodies_show_component_and_safe_expense_documents(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::where('status', 'active')->first();
        $this->assertNotNull($employee);

        $custody = Custody::create([
            'code' => 'CUST-INERTIA-'.now()->year.'-'.random_int(1000, 9999),
            'amount' => 18000,
            'employee_id' => $employee->id,
            'status' => 'approved',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);
        CustodyExpense::create([
            'custody_id' => $custody->id,
            'type' => 'expenses',
            'expense_category' => 'other',
            'amount' => 50,
            'description' => 'اختبار عرض Inertia',
            'expense_date' => now(),
            'documents' => null,
            'created_by' => $this->superadmin->id,
        ]);

        $response = $this->get(route('custodies.show', $custody), $this->inertiaHeaders());
        $response->assertOk();
        $this->assertInertiaLike($response, 'Custodies/Show', ['custody', 'custody.id', 'custody.expenses']);

        $page = $this->inertiaPageFromTestResponse($response);
        $expenses = Arr::get($page['props'], 'custody.expenses');
        $this->assertIsArray($expenses);
        $this->assertNotEmpty($expenses);
        $this->assertArrayHasKey('documents', $expenses[0]);
        $this->assertIsArray($expenses[0]['documents']);
    }

    #[Test]
    public function superadmin_approve_accountant_step_sets_custody_fully_approved(): void
    {
        $this->actingAs($this->superadmin, 'web');

        $employee = User::forCustodyEmployeeRoster()->first();
        $this->assertNotNull($employee);

        $custody = Custody::create([
            'code' => 'CUST-1STEP-'.time(),
            'amount' => 7500,
            'employee_id' => $employee->id,
            'status' => 'pending_accountant_approval', 'payment_method' => 'cash',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
        ]);

        $response = $this->post(
            route('custodies.approve-accountant', $custody),
            [],
            $this->inertiaHeaders()
        );
        $response->assertRedirect();

        $custody->refresh();
        $this->assertSame('approved', $custody->status);
        $this->assertNotNull($custody->accountant_approved_at);
        $this->assertNotNull($custody->admin_approved_at);
        $this->assertSame((int) $this->superadmin->id, (int) $custody->accountant_approved_by);
        $this->assertSame((int) $this->superadmin->id, (int) $custody->admin_approved_by);
    }

    #[Test]
    public function custodies_store_staff_with_create_only_goes_pending_admin_approval(): void
    {
        $employee = User::forCustodyEmployeeRoster()->first();
        $this->assertNotNull($employee);

        $creator = User::createTrusted([
            'name' => 'موظف ينشئ عهدة',
            'email' => 'custody-creator-'.uniqid('', true).'@test.local',
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
            'role' => 'staff',
            'status' => 'active',
            'email_verified_at' => now(),
            'permissions' => ['finance.custodies.view', 'finance.custodies.create'],
        ]);

        $this->actingAs($creator, 'web');
        $givenAt = now()->subDay()->format('Y-m-d\TH:i');
        $response = $this->post(route('custodies.store'), ['payment_method' => 'cash', 
            'amount' => 2500,
            'employee_id' => $employee->id,
            'purpose' => 'اختبار انتظار أدمن',
            'notes' => '',
            'given_at' => $givenAt, 'payment_method' => 'cash',
            'projects' => [],
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $custody = Custody::latest('id')->first();
        $this->assertNotNull($custody);
        $this->assertSame(Custody::STATUS_PENDING_ADMIN_APPROVAL, $custody->status);
        $this->assertNull($custody->admin_approved_at);
    }

    #[Test]
    public function custodies_store_with_activate_on_create_permission_auto_activates(): void
    {
        $employee = User::forCustodyEmployeeRoster()->first();
        $this->assertNotNull($employee);

        $creator = User::createTrusted([
            'name' => 'موظف بتفعيل فوري',
            'email' => 'custody-skip-'.uniqid('', true).'@test.local',
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
            'role' => 'staff',
            'status' => 'active',
            'email_verified_at' => now(),
            'permissions' => [
                'finance.custodies.view',
                'finance.custodies.create',
                'finance.custodies.activate_on_create',
            ],
        ]);

        $this->actingAs($creator, 'web');
        $response = $this->post(route('custodies.store'), ['payment_method' => 'cash', 
            'amount' => 1200,
            'employee_id' => $employee->id,
            'purpose' => 'اختبار تخطي انتظار أدمن',
            'notes' => '',
            'given_at' => '', 'payment_method' => 'cash',
            'projects' => [],
        ], $this->inertiaHeaders());

        $response->assertRedirect();
        $custody = Custody::latest('id')->first();
        $this->assertNotNull($custody);
        $this->assertSame(Custody::STATUS_APPROVED, $custody->status);
        $this->assertNotNull($custody->admin_approved_at);
    }

    #[Test]
    public function admin_role_without_finance_custodies_approve_slug_can_approve_admin_step(): void
    {
        $employee = User::forCustodyEmployeeRoster()->first();
        $this->assertNotNull($employee);

        $admin = User::createTrusted([
            'name' => 'أدمن عمود بدون slug اعتماد',
            'email' => 'admin-col-'.uniqid('', true).'@test.local',
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
            'role' => 'admin',
            'status' => 'active',
            'email_verified_at' => now(),
            'permissions' => ['finance.custodies.view'],
        ]);

        $this->assertFalse(
            in_array('finance.custodies.approve', (array) ($admin->fresh()->permissions ?? []), true),
            'Fixture admin must not hold finance.custodies.approve in direct user permissions'
        );

        $custody = Custody::create([
            'code' => 'CUST-ADM-'.time(),
            'amount' => 4000,
            'employee_id' => $employee->id,
            'status' => Custody::STATUS_PENDING_ADMIN_APPROVAL, 'payment_method' => 'cash',
            'created_by' => $this->superadmin->id,
            'given_at' => now(),
            'accountant_approved_by' => $this->superadmin->id,
            'accountant_approved_at' => now(),
        ]);

        $this->actingAs($admin, 'web');
        $response = $this->post(
            route('custodies.approve-admin', $custody),
            [],
            $this->inertiaHeaders()
        );
        $response->assertRedirect();

        $custody->refresh();
        $this->assertSame(Custody::STATUS_APPROVED, $custody->status);
        $this->assertNotNull($custody->admin_approved_at);
        $this->assertSame((int) $admin->id, (int) $custody->admin_approved_by);
    }
}
