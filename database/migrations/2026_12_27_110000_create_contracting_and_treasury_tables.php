<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المستخلصات وفواتير الموردين والالتزامات والخزائن والشيكات والتسهيلات والضمانات والاعتمادات. */
return new class extends Migration
{
    /** صلاحية جديدة => الصلاحية المالية المقابلة التي يأخذها حاملها. */
    private const GRANTS = [
        'finance.suppliers.view' => 'finance.supplier_payments.view',
        'finance.suppliers.create' => 'finance.supplier_payments.create',
        'finance.supplier_invoices.create' => 'finance.supplier_payments.create',
        'finance.supplier_invoices.delete' => 'finance.supplier_payments.delete',
        'finance.progress_claims.view' => 'finance.invoices.view',
        'finance.progress_claims.create' => 'finance.invoices.create',
        'finance.progress_claims.edit' => 'finance.invoices.edit',
        'finance.progress_claims.delete' => 'finance.invoices.delete',
        'finance.progress_claims.approve' => 'finance.expenses.approve',
        'finance.liabilities.view' => 'finance.expenses.view',
        'finance.liabilities.create' => 'finance.expenses.create',
        'finance.liabilities.edit' => 'finance.expenses.edit',
        'finance.liabilities.delete' => 'finance.expenses.delete',
        'finance.liabilities.pay' => 'finance.payments.create',
        'finance.treasury.view' => 'finance.bank_accounts.view',
        'finance.treasury.create' => 'finance.bank_accounts.create',
        'finance.treasury.delete' => 'finance.bank_accounts.delete',
        'finance.cheques.view' => 'finance.payments.view',
        'finance.cheques.create' => 'finance.payments.create',
        'finance.cheques.edit' => 'finance.payments.edit',
        'finance.cheques.delete' => 'finance.payments.delete',
        'finance.bank_instruments.view' => 'finance.bank_accounts.view',
        'finance.bank_instruments.create' => 'finance.bank_accounts.create',
        'finance.bank_instruments.edit' => 'finance.bank_accounts.edit',
        'finance.bank_instruments.delete' => 'finance.bank_accounts.delete',
    ];

    public function up(): void
    {
        // مفتاح ثابت للحسابات التي ينشئها النظام: تغيير اسمها أو كودها لا يفصلها عن قيودها
        Schema::table('chart_of_accounts', fn (Blueprint $t) => $t->string('system_key', 40)->nullable()->index());

        Schema::table('suppliers', function (Blueprint $t) {
            $t->string('kind', 20)->default('supplier')->index(); // supplier | subcontractor
            $t->string('tax_number', 50)->nullable();
            $t->string('commercial_register', 50)->nullable();
        });
        Schema::table('supplier_payments', fn (Blueprint $t) => $t->boolean('is_advance')->default(false));
        Schema::table('payments', fn (Blueprint $t) => $t->boolean('is_advance')->default(false));
        Schema::table('invoices', fn (Blueprint $t) => $t->unsignedBigInteger('progress_claim_id')->nullable()->index());
        Schema::table('bank_accounts', function (Blueprint $t) {
            $t->string('kind', 10)->default('bank'); // bank | cash (خزينة)
            $t->unsignedBigInteger('branch_id')->nullable();
        });

        Schema::create('supplier_invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->unsignedBigInteger('supplier_id')->index();
            $t->string('invoice_number', 100);
            $t->date('invoice_date');
            $t->date('due_date')->index();
            $t->unsignedBigInteger('supply_order_id')->nullable()->index();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->unsignedBigInteger('account_id');
            $t->decimal('subtotal', 15, 2);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('progress_claims', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->string('direction', 15); // client | subcontractor
            $t->string('number', 30);
            $t->unsignedBigInteger('project_id')->index();
            $t->unsignedBigInteger('contract_id')->nullable();
            $t->unsignedBigInteger('client_id')->nullable()->index();
            $t->unsignedBigInteger('supplier_id')->nullable()->index();
            $t->date('claim_date');
            $t->date('due_date')->nullable();
            $t->string('status', 15)->default('draft');
            $t->json('items');
            $t->decimal('gross', 15, 2)->default(0);
            foreach (['retention', 'tax', 'withholding'] as $part) {
                $t->decimal("{$part}_percent", 5, 2)->default(0);
                $t->decimal("{$part}_amount", 15, 2)->default(0);
            }
            $t->decimal('advance_deduction', 15, 2)->default(0);
            $t->decimal('other_deductions', 15, 2)->default(0);
            $t->string('deductions_note')->nullable();
            $t->decimal('net', 15, 2)->default(0);
            $t->decimal('retention_released', 15, 2)->default(0);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['direction', 'status']);
            $t->unique('number');
        });

        Schema::create('liabilities', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->string('type', 20)->index();
            $t->string('party');
            $t->string('description');
            $t->decimal('amount', 15, 2);
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('offset_account_id')->nullable();
            $t->date('issue_date');
            $t->date('due_date')->index();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('liability_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->foreignId('liability_id')->constrained('liabilities');
            $t->decimal('amount', 15, 2);
            $t->date('payment_date');
            $t->string('payment_method', 30)->default('cash');
            $t->unsignedBigInteger('bank_account_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('cash_transfers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->unsignedBigInteger('from_bank_account_id')->nullable(); // فارغ = النقدية الرئيسية
            $t->unsignedBigInteger('to_bank_account_id')->nullable();
            $t->decimal('amount', 15, 2);
            $t->date('transfer_date')->index();
            $t->string('reference', 100)->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('cheques', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->string('direction', 10); // incoming | outgoing
            $t->string('number', 50);
            $t->string('bank_name')->nullable(); // البنك المسحوب عليه (وارد)
            $t->unsignedBigInteger('bank_account_id')->nullable(); // حسابنا
            $t->decimal('amount', 15, 2);
            $t->date('issue_date');
            $t->date('due_date')->index();
            $t->string('status', 15);
            $t->unsignedBigInteger('client_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->string('party_name')->nullable();
            $t->unsignedBigInteger('account_id')->nullable();
            $t->unsignedBigInteger('payment_id')->nullable()->index();
            $t->unsignedBigInteger('supplier_payment_id')->nullable()->index();
            $t->date('settled_at')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['direction', 'status']);
        });

        Schema::create('bank_instruments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->string('kind', 10); // facility | guarantee | lc
            $t->string('type', 20);
            $t->string('number', 100);
            $t->string('bank_name');
            $t->unsignedBigInteger('bank_account_id')->nullable();
            $t->string('beneficiary')->nullable();
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->decimal('amount', 15, 2);
            $t->string('currency', 3)->default('EGP');
            $t->decimal('exchange_rate', 12, 4)->default(1);
            $t->date('start_date');
            $t->date('end_date');
            $t->date('due_date')->nullable();
            $t->string('status', 15);
            $t->json('documents')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['kind', 'status']);
        });

        Schema::create('bank_instrument_movements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->foreignId('bank_instrument_id')->constrained('bank_instruments')->cascadeOnDelete();
            $t->string('type', 20);
            $t->decimal('amount', 15, 2)->default(0); // بعملة المستند
            $t->decimal('exchange_rate', 12, 4)->default(1);
            $t->date('due_date');
            $t->date('posted_on')->nullable(); // فارغ = قسط مجدول لم يُسدد
            $t->unsignedBigInteger('bank_account_id')->nullable();
            $t->string('notes', 500)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        PermissionRegistryService::syncDefinitionsToPermissions();
        $ids = Permission::withoutGlobalScopes()->whereIn('slug', array_keys(self::GRANTS))->pluck('id', 'slug')->all();
        foreach (Role::withoutGlobalScopes()->get() as $role) {
            $held = $role->permissions()->whereIn('permissions.slug', array_values(self::GRANTS))->pluck('permissions.slug')->all();
            $grant = array_values(array_intersect_key($ids, array_filter(self::GRANTS, fn ($from) => $role->slug === 'superadmin' || in_array($from, $held, true))));
            $grant && $role->permissions()->syncWithoutDetaching($grant);
        }
        PermissionRegistryService::forgetPermissionCaches();
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        foreach (['bank_instrument_movements', 'bank_instruments', 'cheques', 'cash_transfers', 'liability_payments', 'liabilities', 'progress_claims', 'supplier_invoices'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('bank_accounts', fn (Blueprint $t) => $t->dropColumn(['kind', 'branch_id']));
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropIndex(['progress_claim_id']);
            $t->dropColumn('progress_claim_id');
        });
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('is_advance'));
        Schema::table('supplier_payments', fn (Blueprint $t) => $t->dropColumn('is_advance'));
        Schema::table('suppliers', function (Blueprint $t) {
            $t->dropIndex(['kind']);
            $t->dropColumn(['kind', 'tax_number', 'commercial_register']);
        });
        Schema::table('chart_of_accounts', function (Blueprint $t) {
            $t->dropIndex(['system_key']);
            $t->dropColumn('system_key');
        });
    }
};
