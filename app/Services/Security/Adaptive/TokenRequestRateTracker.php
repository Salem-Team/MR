<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

use Illuminate\Support\Facades\Cache;

final class TokenRequestRateTracker
{
    public function incrementAndCheckAbuse(int $personalAccessTokenId): array
    {
        $window = max(10, (int) config('security_adaptive.token_rate_window_seconds', 60));
        $max = max(1, (int) config('security_adaptive.token_rate_max_requests', 300));
        $key = 'sec_tok_rate:'.$personalAccessTokenId;

        $count = (int) Cache::get($key, 0);
        $count++;
        Cache::put($key, $count, $window);

        $abuse = $count > $max;

        return [
            'count' => $count,
            'max' => $max,
            'window_seconds' => $window,
            'abuse' => $abuse,
        ];
    }
}
