<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Lightweight geo lookup with aggressive caching. Provider is configurable; default is none.
 */
final class IpGeoLookupService
{
    /**
     * @return array{country:string|null, lat:float|null, lng:float|null}|null
     */
    public function lookup(string $ip): ?array
    {
        if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
            return ['country' => null, 'lat' => null, 'lng' => null];
        }

        $provider = (string) config('security_adaptive.geo_provider', 'none');
        if ($provider === 'none') {
            return null;
        }

        $ttl = (int) config('security_adaptive.geo_cache_ttl_seconds', 86400);
        $key = 'sec_geo:'.hash('sha256', $ip);

        return Cache::remember($key, $ttl, function () use ($ip, $provider): ?array {
            if ($provider === 'http_ipapi') {
                return $this->lookupIpApiCom($ip);
            }

            return null;
        });
    }

    /**
     * @return array{country:string|null, lat:float|null, lng:float|null}|null
     */
    private function lookupIpApiCom(string $ip): ?array
    {
        try {
            $url = 'http://ip-api.com/json/'.$ip.'?fields=status,countryCode,lat,lon';
            $res = Http::timeout(2)->connectTimeout(1)->get($url);
            if (! $res->ok()) {
                return null;
            }
            $j = $res->json();
            if (! is_array($j) || ($j['status'] ?? '') !== 'success') {
                return null;
            }

            return [
                'country' => isset($j['countryCode']) ? (string) $j['countryCode'] : null,
                'lat' => isset($j['lat']) ? (float) $j['lat'] : null,
                'lng' => isset($j['lon']) ? (float) $j['lon'] : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
