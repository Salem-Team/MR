<?php

use App\Models\Role;
use App\Services\Finance\VoucherService;
use App\Services\PermissionRegistryService;
use App\Services\RbacCacheService;
use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** سندات القبض والصرف: لا نخزن إلا الرقم ورقم الدفتر، والباقي يُقرأ من الحركة المالية نفسها. */
return new class extends Migration
{
    /** صلاحية جديدة => الصلاحية المالية المقابلة التي يأخذها حاملها. */
    private const GRANTS = [
        'finance.vouchers.view' => 'finance.payments.view',
        'finance.vouchers.edit' => 'finance.payments.edit',
        'finance.supplier_payments.view' => 'finance.payments.view',
        'finance.supplier_payments.create' => 'finance.payments.create',
        'finance.supplier_payments.delete' => 'finance.payments.delete',
    ];

    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('type', 10);
            $table->unsignedBigInteger('number');
            $table->string('book_number', 50)->nullable()->index();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->timestamps();
            $table->unique(['type', 'number']);
            $table->unique(['source_type', 'source_id']);
        });

        // عداد منفصل: الرقم لا يُعاد استخدامه، وقفل صفّه يسلسل الإصدار المتزامن
        Schema::create('voucher_counters', function (Blueprint $table) {
            $table->string('type', 10)->primary();
            $table->unsignedBigInteger('last')->default(0);
        });
        DB::table('voucher_counters')->insert([['type' => 'receipt'], ['type' => 'payment']]);

        VoucherService::backfill();

        PermissionRegistryService::syncDefinitionsToPermissions();
        $ids = Permission::withoutGlobalScopes()->whereIn('slug', array_keys(self::GRANTS))->pluck('id', 'slug')->all();
        foreach (Role::withoutGlobalScopes()->get() as $role) {
            $held = $role->permissions()->whereIn('permissions.slug', array_values(self::GRANTS))->pluck('permissions.slug')->all();
            $grant = array_values(array_intersect_key($ids, array_filter(self::GRANTS, fn ($from) => in_array($from, $held, true))));
            $grant && $role->permissions()->syncWithoutDetaching($grant);
        }
        RbacCacheService::bumpVersion();
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('voucher_counters');
    }
};
