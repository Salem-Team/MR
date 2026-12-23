<?php

use App\Models\Finance\ChartOfAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->boolean('accepts_costs')->default(false);
            $table->string('activity_type', 20)->default('operating');
            // اختياري للحسابات القائمة حتى لا يتعطل أي ترحيل يعمل اليوم
            $table->string('cost_center_policy', 20)->default('optional');
            $table->string('analysis_type', 20)->default('general');
            $table->string('statement_impact', 30)->nullable();
        });

        DB::table('chart_of_accounts')->where('account_type', 'expenses')->update(['accepts_costs' => true]);
        DB::table('chart_of_accounts')->whereIn('account_type', ['revenue', 'expenses'])->update(['statement_impact' => 'income_statement']);
        DB::table('chart_of_accounts')->whereNull('statement_impact')->update(['statement_impact' => 'balance_sheet']);
        foreach (DB::table('chart_of_accounts')->get(['id', 'account_type', 'account_name']) as $account) {
            DB::table('chart_of_accounts')->where('id', $account->id)
                ->update(['activity_type' => ChartOfAccount::defaultActivityType((string) $account->account_type, (string) $account->account_name)]);
        }
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropColumn(['accepts_costs', 'activity_type', 'cost_center_policy', 'analysis_type', 'statement_impact']);
        });
    }
};
