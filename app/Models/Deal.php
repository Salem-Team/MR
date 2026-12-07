<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Finance\PriceQuote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const STAGES = [
        'qualification' => 'تأهيل',
        'proposal' => 'عرض',
        'negotiation' => 'تفاوض',
        'won' => 'فوز',
        'lost' => 'خسارة',
    ];

    protected $fillable = [
        'tenant_id',
        'client_id',
        'title',
        'value',
        'currency',
        'stage',
        'owner_id',
        'expected_close_date',
        'price_quote_id',
        'contract_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'expected_close_date' => 'date',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function priceQuote(): BelongsTo
    {
        return $this->belongsTo(PriceQuote::class, 'price_quote_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function getStageLabelAttribute(): string
    {
        return self::STAGES[$this->stage] ?? (string) $this->stage;
    }

    public function scopeOfStage($query, ?string $stage)
    {
        if (! $stage) {
            return $query;
        }

        return $query->where('stage', $stage);
    }

    public function scopeForOwner($query, ?int $ownerId)
    {
        if (! $ownerId) {
            return $query;
        }

        return $query->where('owner_id', $ownerId);
    }

    public function scopeForClient($query, ?int $clientId)
    {
        if (! $clientId) {
            return $query;
        }

        return $query->where('client_id', $clientId);
    }
}
