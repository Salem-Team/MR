<?php

namespace App\Models;

use App\Services\ClientWorkflowService;
use App\Services\InspectionCardService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ClientDocument extends Model
{
    use HasFactory;

    /** أنواع تبويب «متطلبات العميل» — مطابقة لـ requirementKinds في Clients/Show.vue */
    public const REQUIREMENT_TYPES = ['2d', '3d', 'فيديو', 'رسم كروكي', 'صور', self::INSPECTION_CARD];

    public const INSPECTION_CARD = 'بطاقة معاينة';

    /** عقد يحمل مبالغ: لا تراه الأدوار العمياء مالياً. */
    public const CONTRACT_TYPE = 'عقد';

    /** امتدادات ملفات المراحل (CAD/3D بلا MIME موثوق). */
    public const STAGE_EXTENSIONS = 'pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,zip,rar,dwg,dxf,skp,max,3ds,obj,stl,fbx,glb';

    /** أنواع الملفات المالية المخفية عن الأدوار العمياء مالياً. */
    public static function hiddenTypesFor(?User $user, ?Client $client = null): array
    {
        if (! $user?->isMoneyBlind()) {
            return [];
        }

        return array_values(array_filter([
            $user->seesOffer() ? null : ClientJourneyStage::STAGES['pricing'],
            $user->canBoq() ? null : ClientJourneyStage::STAGES['boq'],
            $user->seesOffer() ? null : ClientWorkflowService::LABELS['offer'],
            $user->seesOffer() ? null : ClientWorkflowService::LABELS['boq_pricing'],
            // تحمل مبلغ المعاينة: تظهر لمن يرى المبلغ فقط
            $client && app(InspectionCardService::class)->seesFee($user, $client) ? null : self::INSPECTION_CARD,
            self::CONTRACT_TYPE,
        ]));
    }

    // Allowed MIME types
    public const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/jpeg',
        'image/png',
        'image/gif',
        'application/zip',
    ];

    // Maximum file size (10MB)
    public const MAX_FILE_SIZE = 10 * 1024 * 1024;

    protected $fillable = [
        'tenant_id',
        'client_id',
        'name',
        'filename',
        'original_filename',
        'file_path',
        'file_size',
        'mime_type',
        'file_type',
        'uploaded_by',
        'notes',
        'renew_at',
        'renewal_title',
        'renewal_description',
        'calendar_event_id',
        'renewal_week_before_notified_at',
        'renewal_due_notified_at',
        'review_status',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'renew_at' => 'date',
            'renewal_week_before_notified_at' => 'datetime',
            'renewal_due_notified_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Get the client that owns the document
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Get the user who uploaded the document
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function renewalCalendarEvent(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }

    /**
     * Get download URL
     */
    public function getDownloadUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->file_path);
    }

    /**
     * Get formatted file size
     */
    public function getFormattedFileSizeAttribute(): string
    {
        $bytes = $this->file_size;
        $units = ['B', 'KB', 'MB', 'GB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2).' '.$units[$i];
    }
}
