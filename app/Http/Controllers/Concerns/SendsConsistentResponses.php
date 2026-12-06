<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Consistent response helpers for Inertia (redirect + flash) and API (JSON).
 * Use for clean architecture and predictable client handling.
 */
trait SendsConsistentResponses
{
    /**
     * Redirect back with success flash (Inertia).
     */
    protected function redirectSuccess(string $message, ?string $route = null, array $params = []): RedirectResponse
    {
        if ($route) {
            return redirect()->route($route, $params)->with('success', $message);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Redirect back with error flash (Inertia).
     */
    protected function redirectError(string $message, ?string $route = null, array $params = []): RedirectResponse
    {
        if ($route) {
            return redirect()->route($route, $params)->with('error', $message);
        }

        return redirect()->back()->with('error', $message);
    }

    /**
     * JSON success for API routes (standard envelope).
     */
    protected function jsonSuccess(array $data = [], int $status = 200): JsonResponse
    {
        return ApiResponse::success($data, $status);
    }

    /**
     * JSON error for API routes (standard envelope: success, message, optional code, errors).
     */
    protected function jsonError(string $message, int $status = 422, array $extra = []): JsonResponse
    {
        $code = $extra['code'] ?? null;
        $errors = isset($extra['errors']) && is_array($extra['errors']) ? $extra['errors'] : [];
        $payload = array_diff_key($extra, ['code' => 0, 'errors' => 0]);
        $body = ['success' => false, 'message' => $message];
        if ($code !== null) {
            $body['code'] = $code;
        }
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return response()->json(array_merge($body, $payload), $status);
    }

    /**
     * If request expects JSON (e.g. api/*), return JSON; otherwise redirect with flash.
     */
    protected function successResponse(Request $request, string $message, ?string $route = null, array $params = [], array $jsonData = []): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return $this->jsonSuccess(array_merge(['message' => $message], $jsonData));
        }

        return $this->redirectSuccess($message, $route, $params);
    }

    /**
     * If request expects JSON, return JSON error; otherwise redirect with error flash.
     */
    protected function errorResponse(Request $request, string $message, int $jsonStatus = 422): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return $this->jsonError($message, $jsonStatus);
        }

        return $this->redirectError($message);
    }

    /**
     * Log and return generic server error response (use in catch blocks or exception handler).
     */
    protected function logAndRespondServerError(\Throwable $e, Request $request, string $userMessage = 'حدث خطأ في الخادم. يرجى المحاولة لاحقاً.'): JsonResponse|RedirectResponse
    {
        Log::channel('single')->error('Server error', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
        ]);

        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::serverError($userMessage);
        }

        return $this->redirectError($userMessage);
    }
}
