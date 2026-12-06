<?php

namespace App\Http\Traits;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fault-tolerance for controllers: catch Throwable, log, report, return safe Inertia or JSON response.
 * Use in show/edit methods that load relations and may hit null or DB edge cases.
 */
trait HandlesControllerErrors
{
    /**
     * Return a safe 500 response (Inertia error page or JSON) without exposing exception to user.
     */
    protected function safeErrorResponse(Request $request, \Throwable $e, string $context, array $logContext = []): Response
    {
        if (app()->bound('log')) {
            try {
                \Illuminate\Support\Facades\Log::error($context, array_merge($logContext, [
                    'message' => $e->getMessage(),
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]));
            } catch (\Throwable $logException) {
                // Do not break when logging fails
            }
        }
        report($e);

        $message = 'حدث خطأ في الخادم. يرجى المحاولة لاحقاً.';

        if ($request->header('X-Inertia')) {
            try {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => $message,
                ])->toResponse($request)->setStatusCode(500);
            } catch (\Throwable $inner) {
                return response('<html dir="rtl"><body><h1>خطأ</h1><p>'.htmlspecialchars($message).'</p><a href="/">الرئيسية</a></body></html>', 500)
                    ->header('Content-Type', 'text/html; charset=utf-8');
            }
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], 500);
        }

        return response('<html dir="rtl"><body><h1>خطأ في الخادم</h1><p>'.htmlspecialchars($message).'</p><a href="/">الرئيسية</a></body></html>', 500)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }
}
