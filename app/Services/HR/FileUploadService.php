<?php

namespace App\Services\HR;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileUploadService
{
    // Allowed file types for different contexts
    const ALLOWED_TYPES = [
        'leave_attachments' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
        'certificates' => ['pdf', 'jpg', 'jpeg', 'png'],
        'permission_attachments' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
        'profile_documents' => ['pdf', 'jpg', 'jpeg', 'png'],
    ];

    // Maximum file sizes (in KB)
    const MAX_SIZES = [
        'leave_attachments' => 5120, // 5MB
        'certificates' => 10240, // 10MB
        'permission_attachments' => 5120, // 5MB
        'profile_documents' => 2048, // 2MB
    ];

    // Storage paths
    const STORAGE_PATHS = [
        'leave_attachments' => 'hr/leaves',
        'certificates' => 'hr/certificates',
        'permission_attachments' => 'hr/permission-requests',
        'profile_documents' => 'hr/profiles',
    ];

    /**
     * Upload file with validation and security checks
     */
    public function uploadFile(UploadedFile $file, string $context, ?string $customName = null): array
    {
        try {
            // Validate file type and size
            $this->validateFile($file, $context);

            // Generate secure filename
            $filename = $this->generateSecureFilename($file, $customName);

            // Get storage path
            $storagePath = self::STORAGE_PATHS[$context] ?? 'hr/misc';

            // Store file
            $path = $file->storeAs($storagePath, $filename, 'public');

            // Log upload
            Log::info('File uploaded successfully', [
                'context' => $context,
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $path,
                'size' => $file->getSize(),
            ]);

            return [
                'success' => true,
                'path' => $path,
                'filename' => $filename,
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
                'url' => Storage::disk('public')->url($path),
            ];
        } catch (\Exception $e) {
            Log::error('File upload failed', [
                'context' => $context,
                'error' => $e->getMessage(),
                'file_name' => $file->getClientOriginalName(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Validate uploaded file
     */
    protected function validateFile(UploadedFile $file, string $context): void
    {
        // Check if context is valid
        if (! isset(self::ALLOWED_TYPES[$context])) {
            throw new \InvalidArgumentException("Invalid upload context: {$context}");
        }

        // Check file extension
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::ALLOWED_TYPES[$context])) {
            throw new \InvalidArgumentException(
                "File type '{$extension}' not allowed for {$context}. Allowed types: ".
                implode(', ', self::ALLOWED_TYPES[$context])
            );
        }

        // Check file size
        $maxSize = self::MAX_SIZES[$context] * 1024; // Convert KB to bytes
        if ($file->getSize() > $maxSize) {
            throw new \InvalidArgumentException(
                'File size exceeds maximum allowed size of '.self::MAX_SIZES[$context].'KB'
            );
        }

        // Check if file is actually uploaded
        if (! $file->isValid()) {
            throw new \InvalidArgumentException('Invalid file upload');
        }

        // Additional security checks
        $this->performSecurityChecks($file);
    }

    /**
     * Perform additional security checks
     */
    protected function performSecurityChecks(UploadedFile $file): void
    {
        // Check MIME type matches extension
        $mimeType = $file->getMimeType();
        $extension = strtolower($file->getClientOriginalExtension());

        $allowedMimeTypes = [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ];

        if (isset($allowedMimeTypes[$extension]) && ! in_array($mimeType, $allowedMimeTypes[$extension])) {
            throw new \InvalidArgumentException('File MIME type does not match extension');
        }

        // Check for executable files (additional security)
        $dangerousExtensions = ['exe', 'bat', 'cmd', 'com', 'pif', 'scr', 'vbs', 'js', 'jar', 'php', 'asp'];
        if (in_array($extension, $dangerousExtensions)) {
            throw new \InvalidArgumentException('Executable files are not allowed');
        }

        // Check file content for basic validation (for images)
        if (in_array($extension, ['jpg', 'jpeg', 'png'])) {
            $imageInfo = @getimagesize($file->getPathname());
            if ($imageInfo === false) {
                throw new \InvalidArgumentException('Invalid image file');
            }
        }
    }

    /**
     * Generate secure filename
     */
    protected function generateSecureFilename(UploadedFile $file, ?string $customName = null): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if ($customName) {
            // Sanitize custom name
            $customName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $customName);

            return $customName.'_'.time().'.'.$extension;
        }

        // Generate UUID-based filename
        return Str::uuid().'.'.$extension;
    }

    /**
     * Delete file from storage
     */
    public function deleteFile(string $path): bool
    {
        try {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);

                Log::info('File deleted successfully', ['path' => $path]);

                return true;
            }

            return false;
        } catch (\Exception $e) {
            Log::error('File deletion failed', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Get file info
     */
    public function getFileInfo(string $path): ?array
    {
        try {
            if (! Storage::disk('public')->exists($path)) {
                return null;
            }

            $fullPath = Storage::disk('public')->path($path);

            return [
                'path' => $path,
                'url' => Storage::disk('public')->url($path),
                'size' => Storage::disk('public')->size($path),
                'last_modified' => Storage::disk('public')->lastModified($path),
                'mime_type' => Storage::disk('public')->mimeType($path),
                'exists' => true,
            ];
        } catch (\Exception $e) {
            Log::error('Failed to get file info', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Clean up old files (for maintenance)
     */
    public function cleanupOldFiles(string $context, int $daysOld = 30): int
    {
        try {
            $storagePath = self::STORAGE_PATHS[$context] ?? 'hr/misc';
            $files = Storage::disk('public')->files($storagePath);
            $deletedCount = 0;
            $cutoffTime = now()->subDays($daysOld)->timestamp;

            foreach ($files as $file) {
                $lastModified = Storage::disk('public')->lastModified($file);

                if ($lastModified < $cutoffTime) {
                    if (Storage::disk('public')->delete($file)) {
                        $deletedCount++;
                    }
                }
            }

            Log::info('File cleanup completed', [
                'context' => $context,
                'deleted_count' => $deletedCount,
                'days_old' => $daysOld,
            ]);

            return $deletedCount;
        } catch (\Exception $e) {
            Log::error('File cleanup failed', [
                'context' => $context,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Validate file download request
     */
    public function validateDownloadRequest(string $path, int $userId): bool
    {
        try {
            // Check if file exists
            if (! Storage::disk('public')->exists($path)) {
                return false;
            }

            // Additional access control can be implemented here
            // For example, check if user has permission to download this specific file

            return true;
        } catch (\Exception $e) {
            Log::error('Download validation failed', [
                'path' => $path,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Get storage statistics
     */
    public function getStorageStatistics(): array
    {
        try {
            $stats = [];

            foreach (self::STORAGE_PATHS as $context => $path) {
                $files = Storage::disk('public')->files($path);
                $totalSize = 0;

                foreach ($files as $file) {
                    $totalSize += Storage::disk('public')->size($file);
                }

                $stats[$context] = [
                    'file_count' => count($files),
                    'total_size' => $totalSize,
                    'total_size_mb' => round($totalSize / 1024 / 1024, 2),
                ];
            }

            return $stats;
        } catch (\Exception $e) {
            Log::error('Failed to get storage statistics', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }
}
