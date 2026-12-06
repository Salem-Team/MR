<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustodyDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'custody_id',
        'custody_expense_id',
        'type',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
        'description',
        'uploaded_by',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    /**
     * Get the custody
     */
    public function custody(): BelongsTo
    {
        return $this->belongsTo(Custody::class);
    }

    /**
     * Get the expense
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(CustodyExpense::class, 'custody_expense_id');
    }

    /**
     * Get uploader
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
