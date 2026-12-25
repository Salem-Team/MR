<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountAnalysisController extends Controller
{
    public function store(Request $request, ChartOfAccount $chartOfAccount)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        $data = $request->validateForm([
            'name' => 'required|string|max:150',
            'parent_id' => 'nullable|integer',
        ]);
        $parentId = $data['parent_id'] ?? null;
        // الخاص يتبع عامّاً من نفس الحساب فقط، ولا مستوى ثالث
        abort_if($parentId && ! AccountAnalysis::where('account_id', $chartOfAccount->id)->whereNull('parent_id')->whereKey($parentId)->exists(), 422);

        AccountAnalysis::create([
            'tenant_id' => $chartOfAccount->tenant_id,
            'account_id' => $chartOfAccount->id,
            'parent_id' => $parentId,
            'name' => $data['name'],
        ]);

        return back()->with('success', 'تم إضافة التحليل');
    }

    public function destroy(ChartOfAccount $chartOfAccount, AccountAnalysis $analysis)
    {
        $this->authorize('finance.chart_of_accounts.edit');
        abort_unless($analysis->account_id === $chartOfAccount->id, 404);

        $ids = AccountAnalysis::where('parent_id', $analysis->id)->pluck('id')->push($analysis->id);
        // الجداول مباشرة: المحذوف مؤقتاً ما زال يشير للتحليل
        $used = collect(['journal_entry_lines', 'expenses', 'custody_expenses'])
            ->contains(fn (string $table) => DB::table($table)->whereIn('analysis_id', $ids)->exists());
        if ($used) {
            return back()->withErrors(['analysis' => 'التحليل مستخدم في حركات ولا يمكن حذفه']);
        }
        $analysis->delete();

        return back()->with('success', 'تم حذف التحليل');
    }
}
