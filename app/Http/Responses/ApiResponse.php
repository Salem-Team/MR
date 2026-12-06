<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * Standard API response envelope for enterprise consistency.
 * Use for all API (api/*) error and success responses.
 */
final class ApiResponse
{
    public static function success(array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(array_merge(['success' => true], $data), $status);
    }

    /**
     * Standard envelope: { success: true, message: string, data: mixed }.
     * Use for all API CRUD responses.
     */
    public static function data(mixed $data, string $message = '', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(string $message, int $status = 422, ?string $code = null, array $errors = []): JsonResponse
    {
        $body = [
            'success' => false,
            'message' => $message,
        ];
        if ($code !== null) {
            $body['code'] = $code;
        }
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }

    public static function unauthorized(string $message = 'عذراً، ليس لديك الصلاحية للوصول.'): JsonResponse
    {
        return self::error($message, 403, 'UNAUTHORIZED');
    }

    public static function notFound(string $message = 'المورد غير موجود.'): JsonResponse
    {
        return self::error($message, 404, 'NOT_FOUND');
    }

    public static function validation(array $errors, string $message = 'بيانات غير صالحة.'): JsonResponse
    {
        return self::error($message, 422, 'VALIDATION_FAILED', $errors);
    }

    public static function serverError(string $message = 'حدث خطأ في الخادم. يرجى المحاولة لاحقاً.'): JsonResponse
    {
        return self::error($message, 500, 'SERVER_ERROR');
    }
}
