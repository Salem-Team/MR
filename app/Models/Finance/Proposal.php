<?php

namespace App\Models\Finance;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Proposal extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'proposal_number',
        'client_id',
        'client_name',
        'client_email',
        'client_phone',
        'client_address',
        'items',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'total',
        'currency',
        'status',
        'proposal_date',
        'expiry_date',
        'description',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'proposal_date' => 'date',
            'expiry_date' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($proposal) {
            if (empty($proposal->proposal_number)) {
                $proposal->proposal_number = static::generateProposalNumber();
            }
            if (empty($proposal->created_by)) {
                $proposal->created_by = auth()->id();
            }
        });
    }

    public static function generateProposalNumber(): string
    {
        $year = Carbon::now()->format('Y');
        $last = static::withTrashed()->whereYear('created_at', $year)->orderBy('id', 'desc')->first();

        if ($last && preg_match('/PROP-(\d+)-(\d+)/', $last->proposal_number ?? '', $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return 'PROP-'.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function getAmountAttribute(): float
    {
        return (float) $this->total;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('proposal_number', 'like', "%{$search}%")
                ->orWhere('client_name', 'like', "%{$search}%");
        });
    }

    public function scopeOfStatus($query, ?string $status)
    {
        if (! $status) {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function scopeForClient($query, ?int $clientId)
    {
        if (! $clientId) {
            return $query;
        }

        return $query->where('client_id', $clientId);
    }
}
