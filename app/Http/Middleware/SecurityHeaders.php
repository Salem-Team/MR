<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add security-related HTTP headers to all responses.
 * Does not change business logic; only adds headers.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Generate nonce per request for CSP (script-src and style-src). Blade and Vuetify use it.
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);

        $response = $next($request);

        // منع التضمين في iframe — في الإنتاج صارم؛ في local نخففها حتى تعمل المعاينة داخل المحرر/iframe
        // وتختفي أخطاء مثل: Unsafe attempt to load URL … from frame with URL chrome-error://chromewebdata/
        if (app()->environment('local')) {
            $response->headers->remove('X-Frame-Options');
        } else {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        // Prevent MIME sniffing (XSS vector)
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Legacy browsers; modern mitigations rely on CSP above.
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // Referrer: send full URL to same-origin, minimal to others
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // ميزات حساسة: السماح لنفس الأصل فقط (شات المهام — كاميرا/ميكروفون/موقع مثل واتساب)
        $response->headers->set(
            'Permissions-Policy',
            'accelerometer=(), camera=(self), geolocation=(self), gyroscope=(), magnetometer=(), microphone=(self), payment=(), usb=()'
        );

        // CSP: nonce-based in production (no unsafe-inline); local keeps unsafe-inline for Vite HMR
        $csp = $this->buildCsp($nonce);
        if ($csp !== '') {
            $response->headers->set('Content-Security-Policy', $csp);
            // حل جذري: فرض style-src دائماً لاحتواء 'unsafe-inline' و'unsafe-hashes' (Vuetify/Inertia/video/flatpickr
            // تحقن أنماطاً بدون nonce). منع أي طبقة أخرى (أو نسخة قديمة) من إرسال style-src بنونس فقط.
            $csp = $response->headers->get('Content-Security-Policy', '');
            $safeStyleSrc = "style-src 'self' 'unsafe-inline' 'unsafe-hashes' https: http:";
            // Replace only style-src (not style-src-elem) so style-src-elem is left as built
            $csp = preg_replace("/\s*style-src(?!-elem)\s+[^;]+/i", ' '.$safeStyleSrc, $csp);
            $response->headers->set('Content-Security-Policy', trim($csp, '; '));
        }

        // HSTS: only when HTTPS is forced in production (avoid breaking dev)
        if ($this->shouldAddHsts()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // Reduce exposure of server info
        $response->headers->remove('X-Powered-By');

        return $response;
    }

    /**
     * Build Content-Security-Policy.
     * - Local (or request from localhost/127.0.0.1): relaxed for Vite HMR and to avoid
     *   CSP blocking inline scripts (nonce mismatch with cache or env).
     * - Production (and not localhost): strict scripts (nonce only); styles allow unsafe-inline.
     */
    private function buildCsp(string $nonce): string
    {
        $request = app()->has('request') ? request() : null;
        $isLocalHost = $request && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true);
        $isLocal = app()->environment('local') || $isLocalHost;

        if ($isLocal) {
            // localhost و 127.0.0.1 معاً — يتوافق مع app.blade + vite host: true
            $viteOrigins = 'http://localhost:5173 http://127.0.0.1:5173';
            $viteWs = 'ws://localhost:5173 ws://127.0.0.1:5173';

            return implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' {$viteOrigins} https: http:",
                "script-src-elem 'self' 'unsafe-inline' {$viteOrigins} https: http:",
                "connect-src 'self' wss: ws: {$viteOrigins} {$viteWs} https: http:",
                "style-src 'self' 'unsafe-inline' 'unsafe-hashes' {$viteOrigins} https: http:",
                "style-src-elem 'self' 'unsafe-inline' 'unsafe-hashes' {$viteOrigins} https: http:",
                "img-src 'self' data: blob: https: http:",
                "font-src 'self' data: https://fonts.bunny.net https: http:",
                "frame-src 'self' https://www.openstreetmap.org https://www.google.com",
                'frame-ancestors *',
                "base-uri 'self'",
                "form-action 'self'",
            ]);
        }

        // PRODUCTION: nonce + strict-dynamic — الحِزم الديناميكية (Vite import() / Inertia lazy pages)
        // تُنشئ &lt;script src&gt; من شيفرة موثوقة؛ بدون strict-dynamic بعض المتصفحات + CSP تُسقط الـ chunks → شاشة بيضاء.
        // https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/script-src#strict-dynamic
        $nonceAttr = $nonce !== '' ? "'nonce-{$nonce}'" : '';
        $strictDyn = "'strict-dynamic'";
        $scriptSrc = trim("'self' {$nonceAttr} {$strictDyn} https: http:");
        $scriptSrcElem = trim("'self' {$nonceAttr} {$strictDyn} https: http:");
        $styleSrc = "'self' 'unsafe-inline' 'unsafe-hashes' https: http:";

        return implode('; ', [
            "default-src 'self'",
            "script-src {$scriptSrc}",
            "script-src-elem {$scriptSrcElem}",
            "style-src {$styleSrc}",
            "style-src-elem {$styleSrc}",
            "img-src 'self' data: blob: https: http:",
            "font-src 'self' data: https://fonts.bunny.net https: http:",
            // Reverb / Echo / أي WebSocket على نفس النطاق أو خدمات خارجية
            "connect-src 'self' https: http: wss: ws:",
            "frame-src 'self' https://www.openstreetmap.org https://www.google.com",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "worker-src 'self' blob:",
        ]);
    }

    private function shouldAddHsts(): bool
    {
        if (config('app.env') !== 'production') {
            return false;
        }

        $url = config('app.url');
        if (! is_string($url) || $url === '') {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return strtolower($scheme ?? '') === 'https';
    }
}
