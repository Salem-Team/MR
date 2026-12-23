<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\Finance\AssetDepreciationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AssetDepreciationController extends Controller
{
    public function update(Request $request, Asset $asset)
    {
        $asset->update($request->validateForm([
            'purchase_price' => 'required|numeric|min:0.01|max:999999999999',
            'scrap_value' => 'required|numeric|min:0|lt:purchase_price',
            'depreciation_method' => ['required', Rule::in(array_keys(AssetDepreciationService::METHODS))],
            'useful_life_months' => 'required|integer|min:1|max:1200',
            'depreciation_start_date' => 'required|date',
        ]));

        return back()->with('success', 'تم حفظ بيانات الإهلاك');
    }

    public function addition(Request $request, Asset $asset)
    {
        $data = $request->validateForm([
            'added_on' => 'required|date',
            'amount' => 'required|numeric|min:0.01|max:999999999999',
            'description' => 'required|string|max:255',
        ]);
        $asset->additions()->create($data + ['user_id' => $request->user()->id]);

        return back()->with('success', 'تمت إضافة القيمة للأصل');
    }

    public function run(Request $request, AssetDepreciationService $service)
    {
        $data = $request->validateForm(['period' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]]);
        try {
            $count = $service->run($data['period']);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['period' => $e->getMessage()]);
        }

        return back()->with('success', $count ? "تم قيد إهلاك {$count} أصل" : 'لا يوجد إهلاك مستحق لهذا الشهر');
    }
}
