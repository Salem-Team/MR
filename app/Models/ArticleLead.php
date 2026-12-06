<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleLead extends Model
{
    protected $fillable = [
        'resource_article_id',
        'name',
        'email',
        'phone',
        'message',
        'source_url',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(ResourceArticle::class, 'resource_article_id');
    }
}
