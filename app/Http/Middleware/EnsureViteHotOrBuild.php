<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * حل جذري لـ 5173:
 * - إذا كان hot موجوداً وخادم Vite غير شغال → نزيل hot ونستخدم الـ build.
 * - إذا كان المنفذ مفتوحاً لكن pre-bundle غير متسق (504 Outdated Optimize Dep أو فشل جلب vue) → نزيل hot ونستخدم الـ build.
 * بعدها الصفحة تحمّل الأصول من 8000 (manifest) ولا تبقى عالقة على 5173.
 */
class EnsureViteHotOrBuild
{
    private const VITE_HOST = 'localhost';

    private const VITE_PORT = 5173;

    private const CONNECT_TIMEOUT_SEC = 0.5;

    private const PROBE_TIMEOUT_SEC = 1.5;

    /** @var array{at: float, ok: bool}|null */
    private static ?array $optimizedDepProbeCache = null;

    private const OPTIMIZED_DEP_PROBE_TTL_SEC = 2.0;

    public function handle(Request $request, Closure $next): Response
    {
        $hotPath = public_path('hot');

        // طوارئ من المتصفح بعد فشل إعادة التحميل (504 Outdated Optimize Dep): إزالة hot والتحول لـ /build
        if (app()->environment('local')
            && $request->query('_strip_vite_hot') === '1'
            && is_file($hotPath)) {
            @unlink($hotPath);
            self::$optimizedDepProbeCache = null;

            return redirect()->to($request->url())->setStatusCode(302);
        }

        // إذا طلبنا استخدام الـ build فقط (VITE_USE_BUILD=true) احذف hot دائماً حتى @vite() يستخدم الـ manifest
        if (config('app.vite_use_build', false) && is_file($hotPath)) {
            @unlink($hotPath);

            return $next($request);
        }

        // الاختبارات بتشتغل على نفس المجلد: ما تمسحش hot بتاع سيرفر التطوير الشغال.
        if (app()->runningUnitTests()) {
            return $next($request);
        }

        // الإنتاج: دائماً استخدم الـ build ولا نترك ملف hot قديماً
        if (! app()->environment('local')) {
            if (is_file($hotPath)) {
                @unlink($hotPath);
            }

            return $next($request);
        }

        if (! is_file($hotPath)) {
            return $next($request);
        }

        // محلي: ملف hot قديم (بعد إيقاف npm run dev) يجبر @vite على 5173 → لا يُحمّل JS/CSS ويظهر HTML عارٍ. إن وُجد build صالح نزيل hot.
        if (! $this->viteDevServerReachable($hotPath) && $this->viteBuildLooksComplete()) {
            @unlink($hotPath);

            return $next($request);
        }

        // المنفذ مفتوح لكن طلب vue المحسّن يفشل (504 deps قديمة، ملف ناقص، إلخ) → نفس الدومين + build يعيد واجهة تعمل دون إعادة تشغيل يدوية.
        try {
            if ($this->viteDevServerReachable($hotPath) && $this->viteBuildLooksComplete() && ! $this->viteOptimizedVueDepRespondsOk($hotPath)) {
                @unlink($hotPath);
                self::$optimizedDepProbeCache = null;

                return $next($request);
            }
        } catch (\Throwable $e) {
            Log::channel('single')->warning('EnsureViteHotOrBuild: probe skipped', [
                'message' => $e->getMessage(),
            ]);
        }

        return $next($request);
    }

    /**
     * manifest + ملف entry الرئيسي موجودان — لا نحذف manifest أبداً (كان يسبب اختفاء كل الأصول).
     */
    private function viteBuildLooksComplete(): bool
    {
        $manifestPath = public_path('build/manifest.json');
        if (! is_file($manifestPath)) {
            return false;
        }
        $manifest = @json_decode((string) @file_get_contents($manifestPath), true);
        if (! is_array($manifest)) {
            return false;
        }
        $mainEntry = $manifest['resources/js/main.js']['file'] ?? null;
        if (! is_string($mainEntry) || $mainEntry === '') {
            return false;
        }
        $normalized = str_replace('\\', '/', $mainEntry);

        return is_file(public_path('build/'.$normalized));
    }

    /**
     * التحقق من أن خادم Vite يستجيب (host/port من public/hot إن وُجدت).
     */
    private function viteDevServerReachable(?string $hotPath = null): bool
    {
        [$host, $port] = $this->viteHostPortFromHot($hotPath);

        $candidates = array_unique([$host, '127.0.0.1', 'localhost']);
        foreach ($candidates as $h) {
            $errno = 0;
            $errstr = '';
            $fp = @fsockopen($h, $port, $errno, $errstr, self::CONNECT_TIMEOUT_SEC);
            if (is_resource($fp)) {
                fclose($fp);

                return true;
            }
        }

        return false;
    }

    /**
     * يطابق منطق Vite: طلب vue.js مع ?v=browserHash الحالي من _metadata.json يجب أن يعطي 200/304.
     * طلب بدون ?v= غالباً لا يُظهر 504 حتى عند تعارض المتصفح، لذلك نقرأ الهاش من القرص.
     */
    private function viteOptimizedVueDepRespondsOk(string $hotPath): bool
    {
        $now = microtime(true);
        if (self::$optimizedDepProbeCache !== null
            && ($now - self::$optimizedDepProbeCache['at']) < self::OPTIMIZED_DEP_PROBE_TTL_SEC) {
            return self::$optimizedDepProbeCache['ok'];
        }

        $ok = $this->probeViteOptimizedVueDep($hotPath);
        self::$optimizedDepProbeCache = ['at' => $now, 'ok' => $ok];

        return $ok;
    }

    private function probeViteOptimizedVueDep(string $hotPath): bool
    {
        $origin = $this->viteOriginFromHotFile($hotPath);
        if ($origin === null) {
            return false;
        }

        // الـ entry يجب أن يستجيب — إن لم يكن، المنفذ «حي» لكن Vite غير جاهز
        if (! $this->httpHeadOk($origin.'/resources/js/main.js')) {
            return false;
        }

        $metaPath = base_path('node_modules/.vite/deps/_metadata.json');
        if (! is_file($metaPath)) {
            // لا يوجد كاش deps بينما السيرفر يعمل: غالباً حُذف .vite أو تعارض — نفضّل build إن وُجد
            return ! $this->viteBuildLooksComplete();
        }

        $raw = @file_get_contents($metaPath);
        $meta = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($meta)) {
            return false;
        }

        $browserHash = $meta['optimized']['vue']['browserHash'] ?? null;
        if (! is_string($browserHash) || $browserHash === '') {
            return true;
        }

        $url = $origin.'/node_modules/.vite/deps/vue.js?v='.rawurlencode($browserHash);

        return $this->httpHeadOk($url);
    }

    /**
     * لا تستخدم get_headers() مع مسارات Vite — يرسل GET وقد يحمّل main.js كاملاً في الذاكرة → 500 على كل الطلبات (/dashboard، /ping).
     */
    private function httpHeadOk(string $url): bool
    {
        try {
            $timeout = max(1, (int) ceil(self::PROBE_TIMEOUT_SEC));
            $response = Http::timeout($timeout)
                ->withOptions(['http_errors' => false])
                ->head($url);

            $code = $response->status();

            return $code === 200 || $code === 304;
        } catch (\Throwable) {
            // المنفذ مفتوح (اتفحص قبلها) وما ردش في الوقت: Vite بيجهّز مش عطلان، فلا نمسح hot.
            return true;
        }
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function viteHostPortFromHot(?string $hotPath): array
    {
        $host = self::VITE_HOST;
        $port = self::VITE_PORT;
        if ($hotPath !== null && is_file($hotPath)) {
            $line = trim((string) @file_get_contents($hotPath));
            if ($line !== '' && preg_match('#^https?://([^/:]+)(?::(\d+))?#i', $line, $m)) {
                $host = $m[1];
                if ($host === '[::1]') {
                    $host = '127.0.0.1';
                }
                if (! empty($m[2])) {
                    $port = (int) $m[2];
                }
            }
        }

        return [$host, $port];
    }

    private function viteOriginFromHotFile(string $hotPath): ?string
    {
        if (! is_file($hotPath)) {
            return null;
        }
        $line = trim((string) @file_get_contents($hotPath));
        if ($line === '' || ! preg_match('#^https?://#i', $line)) {
            return null;
        }

        return rtrim(preg_replace('#/+$#', '', $line), '/');
    }
}
