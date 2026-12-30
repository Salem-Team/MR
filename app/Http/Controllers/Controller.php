<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsConsistentResponses;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;
    use SendsConsistentResponses;

    /**
     * Safe per_page for pagination (capped to avoid heavy payloads).
     */
    protected function perPage(Request $request, int $default = 15): int
    {
        return \App\Support\Pagination::perPage($request, $default);
    }

    /** ترتيب القائمة من الرابط على أعمدة الجدول فقط؛ أي قيمة أخرى ترجع للافتراضي. */
    protected function sortByRequest(\Illuminate\Database\Eloquent\Builder $query, Request $request, string $default): void
    {
        $sort = $request->get('sort');
        $columns = [...$query->getModel()->getFillable(), 'id', 'created_at', 'updated_at'];
        $query->orderBy(in_array($sort, $columns, true) ? $sort : $default, $request->get('direction') === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id'); // المتساوي في التاريخ: الأحدث أولاً، ولا يتكرر صف بين صفحتين
    }
}
