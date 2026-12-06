<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted reverse proxies
    |--------------------------------------------------------------------------
    | Comma-separated IPs/CIDRs (e.g. "10.0.0.1,10.0.0.0/8"). Empty = trust none
    | (Request::ip() = direct TCP peer). Set to your load balancer / CDN egress IPs.
    |
    | TRUST_ALL_PROXIES=true restores legacy behavior (not recommended).
    */
    'trust_all' => (bool) env('TRUST_ALL_PROXIES', false),

    'proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRUSTED_PROXIES', ''))
    ))),

];
