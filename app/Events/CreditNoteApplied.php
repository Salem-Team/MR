<?php

namespace App\Events;

use App\Models\Finance\CreditNote;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CreditNoteApplied
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public CreditNote $creditNote
    ) {}
}
