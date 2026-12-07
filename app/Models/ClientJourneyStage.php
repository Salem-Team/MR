<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ClientJourneyStage extends Model
{
    use BelongsToTenant;

    /** مراحل رحلة العميل الثابتة بالترتيب */
    public const STAGES = [
        'site_visit' => 'معاينة',
        'design' => 'تصميم 2D/3D',
        'drawings' => 'لوحات ومقاسات',
        'pricing' => 'تسعير',
        'boq' => 'مقايسة',
    ];

    protected $fillable = [
        'tenant_id',
        'client_id',
        'stage',
        'completed_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'date',
        ];
    }
}
