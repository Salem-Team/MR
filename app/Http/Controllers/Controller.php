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
}
