<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_insurance_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('name');
            $table->decimal('monthly_cost', 10, 2)->default(0);
            $table->decimal('employee_share', 10, 2)->default(0);
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('social_insured')->default(false);
            $table->string('social_insurance_number', 50)->nullable();
            $table->decimal('social_insurable_wage', 10, 2)->nullable();
            $table->date('social_insurance_start_date')->nullable();
            $table->boolean('medical_insured')->default(false);
            $table->string('medical_card_number', 50)->nullable();
            $table->unsignedBigInteger('medical_plan_id')->nullable()->index();
            $table->date('medical_insurance_start_date')->nullable();
        });
        Schema::table('salaries', function (Blueprint $table) {
            $table->decimal('employer_insurance', 10, 2)->default(0);
        });

        // دفاتر قائمة: بدون الحسابين يتوقف صرف راتب أي موظف مؤمَّن عليه
        // account_code فريد على مستوى الجدول كله، والحسابان يتبعان صاحب حساب الرواتب 5100
        $salaries = DB::table('chart_of_accounts')->where('account_code', '5100')->first();
        if (! $salaries) {
            return;
        }
        foreach ([
            ['2400', 'التأمينات الاجتماعية والطبية المستحقة', 'liabilities', 'Credit'],
            ['5800', 'حصة صاحب العمل في التأمينات', 'expenses', 'Debit'],
        ] as [$code, $name, $type, $balance]) {
            if (DB::table('chart_of_accounts')->where('account_code', $code)->exists()) {
                continue;
            }
            DB::table('chart_of_accounts')->insert([
                'tenant_id' => $salaries->tenant_id, 'account_code' => $code, 'account_name' => $name,
                'account_type' => $type, 'normal_balance' => $balance, 'is_active' => true,
                'opening_balance' => 0, 'current_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // الحسابان يبقيان: قد تكون عليهما قيود مرحّلة
        Schema::table('salaries', fn (Blueprint $table) => $table->dropColumn('employer_insurance'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['medical_plan_id']);
            $table->dropColumn(['social_insured', 'social_insurance_number', 'social_insurable_wage', 'social_insurance_start_date',
                'medical_insured', 'medical_card_number', 'medical_plan_id', 'medical_insurance_start_date']);
        });
        Schema::dropIfExists('medical_insurance_plans');
    }
};
