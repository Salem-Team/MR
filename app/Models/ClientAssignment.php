<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** صف مرحلة في رحلة العميل؛ الصف المفتوح (completed_at فارغ) هو المرحلة الحالية. */
class ClientAssignment extends Model
{
    use BelongsToTenant;

    public const STAGES = ['data', 'booking', 'visit', 'design2d', 'meeting', 'price3d', 'design3d', 'materials', 'offer'];

    protected $fillable = ['tenant_id', 'client_id', 'stage', 'user_id', 'assigned_at', 'completed_at', 'meta'];

    protected $casts = ['assigned_at' => 'datetime', 'completed_at' => 'datetime', 'meta' => 'array'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
