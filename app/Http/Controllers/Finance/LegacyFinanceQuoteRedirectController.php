<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\Estimate;
use App\Models\Finance\PriceQuote;
use App\Models\Finance\Proposal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * إعادة توجيه روابط التقديرات/المقترحات القديمة إلى «عروض الأسعار» الموحّدة.
 */
class LegacyFinanceQuoteRedirectController extends Controller
{
    private function allowView(): void
    {
        abort_unless(Gate::any([
            'finance.price_quotes.view',
            'finance.estimates.view',
            'finance.proposals.view',
        ]), 403);
    }

    private function allowCreate(): void
    {
        abort_unless(Gate::any([
            'finance.price_quotes.create',
            'finance.estimates.create',
            'finance.proposals.create',
        ]), 403);
    }

    private function allowEdit(): void
    {
        abort_unless(Gate::any([
            'finance.price_quotes.edit',
            'finance.estimates.edit',
            'finance.proposals.edit',
        ]), 403);
    }

    private function allowDelete(): void
    {
        abort_unless(Gate::any([
            'finance.price_quotes.delete',
            'finance.estimates.delete',
            'finance.proposals.delete',
        ]), 403);
    }

    public function estimatesIndex(Request $request): RedirectResponse
    {
        $this->allowView();

        return redirect()->route('finance.price-quotes.index', $request->query());
    }

    public function estimatesCreate(): RedirectResponse
    {
        $this->allowCreate();

        return redirect()->route('finance.price-quotes.create');
    }

    public function estimatesShow(Estimate $estimate): RedirectResponse
    {
        $this->allowView();
        $q = PriceQuote::query()
            ->where('import_source', 'estimate')
            ->where('import_legacy_id', $estimate->id)
            ->first();
        if ($q) {
            return redirect()->route('finance.price-quotes.show', $q);
        }

        return redirect()->route('finance.price-quotes.index')
            ->with('warning', 'لم يُعثر على عرض السعر المرتبط بهذا التقدير.');
    }

    public function estimatesEdit(Estimate $estimate): RedirectResponse
    {
        $this->allowEdit();
        $q = PriceQuote::query()
            ->where('import_source', 'estimate')
            ->where('import_legacy_id', $estimate->id)
            ->first();
        if ($q) {
            return redirect()->route('finance.price-quotes.edit', $q);
        }

        return redirect()->route('finance.price-quotes.index')
            ->with('warning', 'لم يُعثر على عرض السعر المرتبط بهذا التقدير.');
    }

    public function proposalsIndex(Request $request): RedirectResponse
    {
        $this->allowView();

        return redirect()->route('finance.price-quotes.index', $request->query());
    }

    public function proposalsCreate(): RedirectResponse
    {
        $this->allowCreate();

        return redirect()->route('finance.price-quotes.create');
    }

    public function proposalsShow(Proposal $proposal): RedirectResponse
    {
        $this->allowView();
        $q = PriceQuote::query()
            ->where('import_source', 'proposal')
            ->where('import_legacy_id', $proposal->id)
            ->first();
        if ($q) {
            return redirect()->route('finance.price-quotes.show', $q);
        }

        return redirect()->route('finance.price-quotes.index')
            ->with('warning', 'لم يُعثر على عرض السعر المرتبط بهذا المقترح.');
    }

    public function proposalsEdit(Proposal $proposal): RedirectResponse
    {
        $this->allowEdit();
        $q = PriceQuote::query()
            ->where('import_source', 'proposal')
            ->where('import_legacy_id', $proposal->id)
            ->first();
        if ($q) {
            return redirect()->route('finance.price-quotes.edit', $q);
        }

        return redirect()->route('finance.price-quotes.index')
            ->with('warning', 'لم يُعثر على عرض السعر المرتبط بهذا المقترح.');
    }

    public function estimatesDestroy(Estimate $estimate): RedirectResponse
    {
        $this->allowDelete();
        $q = PriceQuote::query()
            ->where('import_source', 'estimate')
            ->where('import_legacy_id', $estimate->id)
            ->first();
        if (! $q) {
            return redirect()->route('finance.price-quotes.index')
                ->with('warning', 'لم يُعثر على عرض السعر المرتبط بهذا التقدير.');
        }
        if (! in_array($q->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.index')
                ->with('error', 'لا يمكن حذف عرض سعر مقبول أو مرفوض أو منتهٍ.');
        }
        $q->delete();

        return redirect()->route('finance.price-quotes.index')
            ->with('success', 'تم حذف عرض السعر بنجاح');
    }

    public function proposalsDestroy(Proposal $proposal): RedirectResponse
    {
        $this->allowDelete();
        $q = PriceQuote::query()
            ->where('import_source', 'proposal')
            ->where('import_legacy_id', $proposal->id)
            ->first();
        if (! $q) {
            return redirect()->route('finance.price-quotes.index')
                ->with('warning', 'لم يُعثر على عرض السعر المرتبط بهذا المقترح.');
        }
        if (! in_array($q->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.index')
                ->with('error', 'لا يمكن حذف عرض سعر مقبول أو مرفوض.');
        }
        $q->delete();

        return redirect()->route('finance.price-quotes.index')
            ->with('success', 'تم حذف عرض السعر بنجاح');
    }
}
