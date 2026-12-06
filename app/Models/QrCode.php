<?php

namespace App\Models;

use App\Services\QrCodeGeneratorService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

class QrCode extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::created(function (QrCode $qrCode): void {
            $qrCode->generateQrCodeImage();
            if ($qrCode->isDirty('qr_image_path')) {
                $qrCode->saveQuietly();
            }
        });

        static::updating(function (QrCode $qrCode) {
            if ($qrCode->isDirty([
                'content', 'type', 'size', 'margin', 'background_color', 'foreground_color',
                'logo_path', 'logo_size',
            ])) {
                if ($qrCode->getOriginal('qr_image_path')) {
                    app(QrCodeGeneratorService::class)->deleteQrCodeImage($qrCode->getOriginal('qr_image_path'));
                }
                $qrCode->generateQrCodeImage();
            }
        });

        static::deleting(function (QrCode $qrCode) {
            if ($qrCode->qr_image_path) {
                app(QrCodeGeneratorService::class)->deleteQrCodeImage($qrCode->qr_image_path);
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'title',
        'content',
        'type',
        'status',
        'logo_path',
        'logo_size',
        'size',
        'margin',
        'background_color',
        'foreground_color',
        'qr_image_path',
        'scans_count',
        'last_scanned_at',
        'expires_at',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logo_size' => 'integer',
            'size' => 'integer',
            'margin' => 'integer',
            'scans_count' => 'integer',
            'last_scanned_at' => 'datetime',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    // ============ Relationships ============

    /**
     * Get the user that owns the QR code.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // ============ Scopes ============

    /**
     * Scope to filter active QR codes.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope to filter inactive QR codes.
     */
    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    /**
     * Scope to filter expired QR codes.
     */
    public function scopeExpired($query)
    {
        return $query->where('status', 'expired')
            ->orWhere(function ($q) {
                $q->whereNotNull('expires_at')
                    ->where('expires_at', '<', now());
            });
    }

    /**
     * Scope to filter by type.
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope to search QR codes.
     */
    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('title', 'like', "%{$search}%")
                ->orWhere('content', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%");
        });
    }

    /**
     * Scope to filter by user.
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    // ============ Accessors ============

    /**
     * Get the type label in Arabic.
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'text' => 'نص',
            'url' => 'رابط',
            'wifi' => 'واي فاي',
            'phone' => 'هاتف',
            'sms' => 'رسالة نصية',
            'whatsapp' => 'واتساب',
            'skype' => 'سكايب',
            'upi' => 'UPI',
            'email' => 'بريد إلكتروني',
            'vcard' => 'بطاقة اتصال',
            'location' => 'موقع جغرافي',
            default => $this->type,
        };
    }

    /**
     * Get the status label in Arabic.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'active' => 'نشط',
            'inactive' => 'غير نشط',
            'expired' => 'منتهي',
            default => $this->status,
        };
    }

    /**
     * Get the status color for UI.
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'active' => 'green',
            'inactive' => 'gray',
            'expired' => 'red',
            default => 'gray',
        };
    }

    /**
     * Check if QR code is expired.
     */
    public function getIsExpiredAttribute(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return true;
        }

        return false;
    }

    /**
     * Get days since last scan.
     */
    public function getDaysSinceLastScanAttribute(): ?int
    {
        if (! $this->last_scanned_at) {
            return null;
        }

        return $this->last_scanned_at->diffInDays(now());
    }

    // ============ Methods ============

    /**
     * Increment scan count.
     */
    public function incrementScans(): void
    {
        $this->increment('scans_count');
        $this->update(['last_scanned_at' => now()]);
    }

    /**
     * Toggle status between active and inactive.
     */
    public function toggleStatus(): void
    {
        $this->status = $this->status === 'active' ? 'inactive' : 'active';
        $this->save();
    }

    /**
     * Mark as expired.
     */
    public function markAsExpired(): void
    {
        $this->update(['status' => 'expired']);
    }

    /**
     * Generate QR code image.
     */
    public function generateQrCodeImage(): void
    {
        if (! $this->getKey()) {
            return;
        }

        $generator = app(QrCodeGeneratorService::class);

        try {
            // Encode the public scan URL so physical scans are tracked and land on the correct handler.
            $payload = URL::route('qr.scan.public', ['qr' => $this->getKey()], true);

            $logoFsPath = null;
            $logoResizeWidth = null;
            if ($this->logo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->logo_path)) {
                $logoFsPath = \Illuminate\Support\Facades\Storage::disk('public')->path($this->logo_path);
                $size = $this->size ?? 300;
                $pct = max(10, min(100, (int) ($this->logo_size ?? 50)));
                $logoResizeWidth = (int) max(40, min((int) round($size * 0.3), (int) round($size * ($pct / 100))));
            }

            $imagePath = $generator->generateQrCode([
                'content' => $payload,
                'size' => $this->size ?? 300,
                'margin' => $this->margin ?? 10,
                'background_color' => $this->background_color ?? '#FFFFFF',
                'foreground_color' => $this->foreground_color ?? '#000000',
                'logo_path' => $logoFsPath,
                'logo_resize_width' => $logoResizeWidth,
            ]);

            $this->qr_image_path = $imagePath;
        } catch (\Exception $e) {
            \Log::error('QR Code generation failed: '.$e->getMessage(), [
                'qr_code_id' => $this->id,
                'content' => $this->content,
                'type' => $this->type,
            ]);
        }
    }

    /**
     * Get the full URL for the QR image.
     */
    public function getQrImageUrlAttribute(): ?string
    {
        if (! $this->qr_image_path) {
            return null;
        }

        // Check if file exists, if not regenerate it
        if (! \Illuminate\Support\Facades\Storage::disk('public')->exists($this->qr_image_path)) {
            try {
                $this->generateQrCodeImage();
                $this->save();
            } catch (\Exception $e) {
                \Log::error('Failed to regenerate QR code image: '.$e->getMessage(), [
                    'qr_code_id' => $this->id,
                ]);

                return null;
            }
        }

        return asset('storage/'.$this->qr_image_path);
    }

    /**
     * Get the scan URL for this QR code.
     */
    public function getScanUrlAttribute(): string
    {
        return route('qr.scan.public', $this);
    }
}
