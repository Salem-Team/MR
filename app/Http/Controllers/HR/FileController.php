<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Services\HR\FileUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    protected FileUploadService $fileUploadService;

    public function __construct(FileUploadService $fileUploadService)
    {
        $this->fileUploadService = $fileUploadService;
    }

    /**
     * Upload file for HR purposes
     */
    public function upload(Request $request): JsonResponse
    {
        $request->validateForm([
            'file' => 'required|file',
            'context' => 'required|string|in:leave_attachments,certificates,permission_attachments,profile_documents',
            'custom_name' => 'nullable|string|max:100',
        ]);

        $user = Auth::user();

        // Check permissions based on context
        if (! $this->canUploadFile($user, $request->context)) {
            return response()->json(['error' => 'Insufficient permissions to upload files'], 403);
        }

        $result = $this->fileUploadService->uploadFile(
            $request->file('file'),
            $request->context,
            $request->custom_name
        );

        if (! $result['success']) {
            return response()->json(['error' => $result['error']], 422);
        }

        return response()->json([
            'message' => 'File uploaded successfully',
            'file' => $result,
        ]);
    }

    /**
     * Download file with access control
     */
    public function download(Request $request, string $filePath)
    {
        $user = Auth::user();

        // Validate download request
        if (! $this->fileUploadService->validateDownloadRequest($filePath, $user->id)) {
            abort(404, 'File not found or access denied');
        }

        // Check if user has permission to download this file
        if (! $this->canDownloadFile($user, $filePath)) {
            abort(403, 'Access denied');
        }

        if (! Storage::disk('public')->exists($filePath)) {
            abort(404, 'File not found');
        }

        $filename = basename($filePath);

        return Storage::disk('public')->download($filePath, $filename);
    }

    /**
     * Get file information
     */
    public function info(Request $request, string $filePath): JsonResponse
    {
        $user = Auth::user();

        if (! $this->canAccessFileInfo($user, $filePath)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        $fileInfo = $this->fileUploadService->getFileInfo($filePath);

        if (! $fileInfo) {
            return response()->json(['error' => 'File not found'], 404);
        }

        return response()->json([
            'success' => true,
            'file' => $fileInfo,
        ]);
    }

    /**
     * Delete file
     */
    public function delete(Request $request, string $filePath): JsonResponse
    {
        $user = Auth::user();

        if (! $this->canDeleteFile($user, $filePath)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        $success = $this->fileUploadService->deleteFile($filePath);

        if (! $success) {
            return response()->json(['error' => 'Failed to delete file'], 500);
        }

        return response()->json([
            'message' => 'File deleted successfully',
        ]);
    }

    /**
     * Get storage statistics (admin only)
     */
    public function statistics(): JsonResponse
    {
        $user = Auth::user();

        if (! $user->isSuperAdmin() && ! $user->hasPermission('hr.employees.view')) {
            return response()->json(['error' => 'Admin access required'], 403);
        }

        $stats = $this->fileUploadService->getStorageStatistics();

        return response()->json([
            'success' => true,
            'statistics' => $stats,
        ]);
    }

    /**
     * Cleanup old files (admin only)
     */
    public function cleanup(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user->isSuperAdmin() && ! $user->hasPermission('hr.employees.view')) {
            return response()->json(['error' => 'Admin access required'], 403);
        }

        $request->validateForm([
            'context' => 'required|string|in:leave_attachments,certificates,permission_attachments,profile_documents',
            'days_old' => 'nullable|integer|min:1|max:365',
        ]);

        $daysOld = $request->get('days_old', 30);
        $deletedCount = $this->fileUploadService->cleanupOldFiles($request->context, $daysOld);

        return response()->json([
            'message' => "Cleanup completed. {$deletedCount} files deleted.",
            'deleted_count' => $deletedCount,
        ]);
    }

    /**
     * Check if user can upload files for given context
     */
    protected function canUploadFile($user, string $context): bool
    {
        // Admins and HR managers can upload any files
        if ($user->isSuperAdmin() || $user->hasPermission('hr.employees.edit')) {
            return true;
        }

        // Regular employees can upload their own attachments
        $allowedContextsForEmployees = ['leave_attachments', 'permission_attachments', 'profile_documents'];

        return in_array($context, $allowedContextsForEmployees);
    }

    /**
     * Check if user can download specific file
     */
    protected function canDownloadFile($user, string $filePath): bool
    {
        // Admins and HR managers can download any HR files
        if ($user->isSuperAdmin() || $user->hasPermission('hr.employees.view')) {
            return true;
        }

        // For regular employees, check file ownership
        return $this->checkFileOwnership($user, $filePath);
    }

    /**
     * Check if user can access file info
     */
    protected function canAccessFileInfo($user, string $filePath): bool
    {
        return $this->canDownloadFile($user, $filePath);
    }

    /**
     * Check if user can delete file
     */
    protected function canDeleteFile($user, string $filePath): bool
    {
        // Only admins can delete files directly
        if ($user->isSuperAdmin() || $user->hasPermission('hr.employees.delete')) {
            return true;
        }

        // Regular employees can only delete their own files that are not yet processed
        return $this->checkFileOwnership($user, $filePath) && $this->isFileEditable($filePath);
    }

    /**
     * Check if user owns the file
     */
    protected function checkFileOwnership($user, string $filePath): bool
    {
        // Check leaves
        $leave = \App\Models\Leave::where('attachment', $filePath)
            ->where('user_id', $user->id)
            ->first();
        if ($leave) {
            return true;
        }

        // Check permission requests
        $permissionRequest = \App\Models\PermissionRequest::where('attachment', $filePath)
            ->where('user_id', $user->id)
            ->first();
        if ($permissionRequest) {
            return true;
        }

        // Check appreciations (user can view certificates awarded to them)
        $appreciation = \App\Models\Appreciation::where('certificate_path', $filePath)
            ->where('user_id', $user->id)
            ->first();
        if ($appreciation) {
            return true;
        }

        return false;
    }

    /**
     * Check if file is still editable (not processed/approved)
     */
    protected function isFileEditable(string $filePath): bool
    {
        // Check if associated leave is still pending
        $leave = \App\Models\Leave::where('attachment', $filePath)->first();
        if ($leave && $leave->status === 'pending') {
            return true;
        }

        // Check if associated permission request is still pending
        $permissionRequest = \App\Models\PermissionRequest::where('attachment', $filePath)->first();
        if ($permissionRequest && $permissionRequest->status === 'pending') {
            return true;
        }

        return false;
    }
}
