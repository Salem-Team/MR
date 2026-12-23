<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends Model
{
    protected $fillable = ['reconciliation_id', 'line_date', 'description', 'reference', 'amount', 'journal_entry_line_id'];

    protected $casts = ['line_date' => 'date:Y-m-d', 'amount' => 'decimal:2'];

    public function movement(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class, 'journal_entry_line_id');
    }
}
