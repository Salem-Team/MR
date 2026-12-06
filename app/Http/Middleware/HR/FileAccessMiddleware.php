<?php

namespace App\Http\Middleware\HR;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class FileAccessMiddleware
{
    /**
     * Handle an incoming request for file access.
     *
     * This middleware ensures secure access to HR files by:
     * - Validating user authentication
     * - Checking file ownership or admin privileges
     * - Logging file access attempts
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['error' => 'Authentication required'], 401);
        }

        // Get the file path from the request
        $filePath = $this->extractFilePathFromRequest($request);

        if (! $filePath) {
            return response()->json(['error' => 'File path not found'], 400);
        }

        // Check if file exists
        if (! Storage::disk('public')->exists($filePath)) {
            return response()->json(['error' => 'File not found'], 404);
        }

        // Validate file access permissions
        if (! $this->validateFileAccess($user, $filePath, $request)) {
            return response()->json(['error' => 'Access denied to this file'], 403);
        }

        // Log file access
        \Log::info('HR file accessed', [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'file_path' => $filePath,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $next($request);
    }

    /**
     * Extract file path from request
     */
    protected function extractFilePathFromRequest(Request $request): ?string
    {
        // Check if it's a model with file attachment
        $models = ['appreciation', 'leave', 'permissionRequest'];

        foreach ($models as $modelName) {
            $model = $request->route($modelName);
            if ($model) {
                // Different models have different file path attributes
                switch ($modelName) {
                    case 'appreciation':
                        return $model->certificate_path;
                    case 'leave':
                        return $model->attachment;
                    case 'permissionRequest':
                        return $model->attachment;
                }
            }
        }

        // Check direct file path parameter
        return $request->route('filePath') ?? $request->get('file_path');
    }

    /**
     * Validate if user can access the file
     */
    protected function validateFileAccess($user, string $filePath, Request $request): bool
    {
        // Admins and HR managers have access to all HR files
        if ($user->hasRole('admin') || $user->hasRole('hr_manager')) {
            return true;
        }

        // For regular employees, check if they own the file
        return $this->checkFileOwnership($user, $filePath, $request);
    }

    /**
     * Check if user owns the file
     */
    protected function checkFileOwnership($user, string $filePath, Request $request): bool
    {
        // Get the model that contains this file
        $models = ['appreciation', 'leave', 'permissionRequest'];

        foreach ($models as $modelName) {
            $model = $request->route($modelName);
            if ($model && $model->user_id == $user->id) {
                return true;
            }
        }

        // Additional checks based on file path patterns
        if (str_contains($filePath, 'hr/leaves/')) {
            // Check if user owns any leave with this attachment
            $leave = \App\Models\Leave::where('attachment', $filePath)
                ->where('user_id', $user->id)
                ->first();

            return $leave !== null;
        }

        if (str_contains($filePath, 'hr/permission-requests/')) {
            // Check if user owns any permission request with this attachment
            $permissionRequest = \App\Models\PermissionRequest::where('attachment', $filePath)
                ->where('user_id', $user->id)
                ->first();

            return $permissionRequest !== null;
        }

        if (str_contains($filePath, 'hr/certificates/')) {
            // Check if user owns any appreciation with this certificate
            $appreciation = \App\Models\Appreciation::where('certificate_path', $filePath)
                ->where('user_id', $user->id)
                ->first();

            return $appreciation !== null;
        }

        return false;
    }
}
