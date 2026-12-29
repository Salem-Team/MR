<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * مستند موظف (صورة بطاقة، جواز، عقد، شهادة...) — يُخزَّن على قرص خاص
 * ويُقدَّم حصرياً عبر مسارات تنزيل/معاينة مصرّح بها.
 */
class EmployeeDocument extends Model
{
    use BelongsToTenant, SoftDeletes;

    /** أنواع المستندات المعتمدة مع تسمياتها العربية */
    public const TYPES = [
        'id_card' => 'صورة البطاقة',
        'passport' => 'جواز السفر',
        'contract' => 'عقد العمل',
        'certificate' => 'شهادة',
        'cv' => 'السيرة الذاتية',
        'other' => 'أخرى',
    ];

    public const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'zip'];

    /** الحد الأقصى لحجم الملف بالكيلوبايت (10MB) */
    public const MAX_FILE_KB = 10240;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'document_type',
        'name',
        'filename',
        'original_filename',
        'file_path',
        'file_size',
        'mime_type',
        'uploaded_by',
        'notes',
    ];

    protected $appends = ['type_label', 'formatted_file_size', 'is_image', 'is_pdf'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->document_type] ?? self::TYPES['other'];
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function getIsPdfAttribute(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = (float) $this->file_size;
        $units = ['B', 'KB', 'MB', 'GB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2).' '.$units[$i];
    }
}
